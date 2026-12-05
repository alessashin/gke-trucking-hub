/**
 * GKE Logistics Hub - Multi-Project Dynamic-Lot & Dynamic-Region Excel (.xlsx) Importer & Exporter
 * - Dynamically detects ALL lot/package/pkg/item columns from any uploaded Excel file (no hardcoded Lot 2/9/11)
 * - Dynamically detects ALL regions & divisions (no hardcoded 6 regions)
 * - Stores per-school `lot_allocations` JSON + `assigned_lots_label` and persists `projects.lot_schema`
 * - Exports exact project-specific dynamic lot columns & regional tabs
 */

import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';
import _XLSX from 'xlsx';
import {
    db,
    normalizeRegionName,
    sortRegionNames,
    parseJsonSafe,
    normalizeLotKey,
    sortLotKeys,
    formatDynamicAssignedLots
} from './db.js';

const XLSX = _XLSX.default || _XLSX;

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const ROOT_DIR = path.resolve(__dirname, '..');

const REGION_COORDS = {
    'Region XII': [6.375, 124.740],
    'Region VII': [10.315, 123.885],
    'Region VI': [10.720, 122.562],
    'Region VIII': [11.243, 125.003],
    'Region XI': [7.190, 125.455],
    'CARAGA Region': [8.955, 125.544],
    'CAR': [17.595, 120.620],
    'Region I': [16.035, 120.333],
    'Region II': [17.615, 121.726],
    'Region III': [15.035, 120.685],
    'Region IV-A': [14.150, 121.240],
    'Region IX': [7.830, 122.950],
    'Region X': [8.480, 124.650],
    'Region V': [13.140, 123.740],
    'MIMAROPA': [12.850, 121.400],
    'NCR': [14.599, 120.984],
    'BARMM': [7.204, 124.231]
};

const EXACT_COORDS = {
    '130774': [6.375812, 124.743120, 309.0], // New Buenavista ES
    '131034': [6.558300, 124.053100, 85.4],  // Don Modesto Buenaflor Sr. ES
    '130765': [6.372500, 124.748200, 312.5], // Surallah Central ES
    '119842': [10.207842, 123.754120, 45.0],
    '119843': [10.258712, 123.845632, 25.0],
    '303012': [10.312845, 123.893145, 18.0]
};

function computeCoords(schoolId, region, municipality) {
    if (EXACT_COORDS[schoolId]) return EXACT_COORDS[schoolId];
    const [baseLat, baseLng] = REGION_COORDS[region] || [12.879, 121.774];
    const hash = crypto.createHash('md5').update(`${schoolId}:${municipality}`).digest();
    const h = hash.readUInt32BE(0);
    const dlat = ((h % 1000) - 500) / 3000.0;
    const dlng = (((h >>> 10) % 1000) - 500) / 3000.0;
    const alt = Math.round((15 + (h % 200) * 1.4) * 10) / 10;
    return [
        Math.round((baseLat + dlat) * 100000) / 100000,
        Math.round((baseLng + dlng) * 100000) / 100000,
        alt
    ];
}

function excelSerialToDateString(val) {
    if (val === undefined || val === null || val === '') return '';
    if (typeof val === 'number' && val > 20000 && val < 80000) {
        const utcDays = Math.floor(val - 25569);
        const dt = new Date(utcDays * 86400 * 1000);
        if (!Number.isNaN(dt.getTime())) {
            return dt.toISOString().slice(0, 10);
        }
    }
    const s = String(val).trim();
    if (/^\d{5}$/.test(s)) {
        const utcDays = Math.floor(Number(s) - 25569);
        const dt = new Date(utcDays * 86400 * 1000);
        if (!Number.isNaN(dt.getTime())) return dt.toISOString().slice(0, 10);
    }
    return s;
}

function num(v, fallback = 0) {
    if (v === undefined || v === null || v === '') return fallback;
    const n = Number(String(v).replace(/,/g, '').trim());
    return Number.isFinite(n) ? n : fallback;
}

function str(v) {
    if (v === undefined || v === null) return '';
    return String(v).replace(/\r?\n/g, ' ').replace(/\s+/g, ' ').trim();
}

function normalizeStatusVal(raw) {
    const s = str(raw).toLowerCase();
    if (!s) return 'Pending';
    if (s === 'done' || s === 'delivered' || s === 'completed') return 'Done';
    if (s.includes('transit') || s.includes('route')) return 'In-Transit';
    if (s.includes('reject')) return 'Rejected';
    if (s.includes('delay')) return 'Delayed';
    return 'Pending';
}

function sanitizeSheetName(name) {
    const cleaned = String(name || 'Sheet').replace(/[:\\/?*\[\]]/g, ' ').replace(/\s+/g, ' ').trim();
    return (cleaned || 'Sheet').slice(0, 31);
}

function findHeaderRowIndex(rows) {
    const maxScan = Math.min(rows.length, 10);
    for (let i = 0; i < maxScan; i++) {
        const cells = (rows[i] || []).map(c => str(c).toUpperCase());
        const joined = cells.join(' | ');
        if (
            (joined.includes('SCHOOL ID') || joined.includes('SCHOOL_ID') || joined.includes('BEIS')) &&
            (joined.includes('SCHOOL NAME') || joined.includes('SCHOOL_NAME') || joined.includes('NAME OF SCHOOL') || joined.includes('SCHOOL'))
        ) {
            return i;
        }
    }
    return -1;
}

function detectColumnMap(headerRow) {
    const cols = headerRow.map(h => str(h).toUpperCase());
    const findIdx = (...patterns) => {
        for (const p of patterns) {
            const idx = cols.findIndex(c => (typeof p === 'string' ? c === p : p.test(c)));
            if (idx !== -1) return idx;
        }
        return -1;
    };
    return {
        school_id: findIdx('SCHOOL ID', 'SCHOOL_ID', /SCHOOL\s*ID/, /BEIS/),
        school_name: findIdx('SCHOOL NAME', 'SCHOOL_NAME', /NAME\s*OF\s*SCHOOL/, /SCHOOL\s*NAME/),
        region: findIdx('REGION', /^REG\b/, /REGION/),
        division: findIdx('DIVISION', 'SDO', /DIVISION/, /PROVINCE/),
        municipality: findIdx('MUNICIPALITY', 'CITY', /MUNICIPALITY|CITY/),
        barangay: findIdx('BARANGAY', /BRGY|BARANGAY/),
        address: findIdx('COMPLETE ADDRESS', 'ADDRESS', /ADDRESS/),
        contact_person: findIdx('CONTACT PERSON', 'SCHOOL HEAD', 'CUSTODIAN', /CONTACT\s*PERSON|SCHOOL\s*HEAD|PRINCIPAL/),
        contact_position: findIdx('CONTACT POSITION', 'DESIGNATION', /DESIGNATION/),
        contact_email: findIdx('EMAIL', /EMAIL/),
        contact_number: findIdx('CONTACT NO.', 'CONTACT NO', 'CONTACT NUMBER', 'PHONE', /CONTACT\s*NO|MOBILE|PHONE/),
        contract_no: findIdx('CONTRACT NO.', 'CONTRACT NO', 'CONTRACT', /CONTRACT/),
        lot_no: findIdx('LOT NO.', 'LOT NO', 'ASSIGNED LOTS', 'LOTS', /^LOT\s*(NO\.?|NUMBER)?$/),
        total_cartons: findIdx('TOTAL CARTONS', 'TOTAL CARTON', 'GRAND TOTAL CARTONS', 'TOTAL BOXES', 'TOTAL QTY', /TOTAL\s*(CARTON|BOX|QTY|PACKAGE)/),
        warehouse: findIdx('WAREHOUSE', 'HUB', /WAREHOUSE|HUB/),
        received_by: findIdx('RECEIVED BY', /RECEIVED\s*BY/),
        date_received: findIdx('DATE RECEIVED', /DATE\s*RECEIVED|DELIVERY\s*DATE/),
        received_position: findIdx('POSITION', /POSITION/),
        received_contact: findIdx('RECEIVED CONTACT', /CONTACT\s*NO|PHONE/),
        delivery_status: findIdx('STATUS (DONE/PENDING)', 'DELIVERY STATUS', 'STATUS', /STATUS/),
        remarks: findIdx('REMARKS', /REMARK/),
        authorization: findIdx('AUTHORIZATION', /AUTHORIZ/),
        latitude: findIdx('LATITUDE', 'LAT', /^LAT/),
        longitude: findIdx('LONGITUDE', 'LNG', 'LON', /^LON|^LNG/)
    };
}

/**
 * Dynamically scans any spreadsheet header row for lot/package/pkg/item columns:
 * Matches /^(lot|package|pkg|item)\s*#?\s*\w+/i while ignoring generic metadata columns
 * (like "LOT NO.", "ITEM DESCRIPTION", "ITEM NO", "ITEM NAME").
 * Supports both:
 *  - Paired multi-column layout (e.g. "Lot 2" + adjacent "Carton", "CBM", "Vol Wt", "Gross Wt")
 *  - Single-column layout (e.g. "LOT 1", "LOT 5", "PACKAGE A", "PKG 2", "ITEM 3")
 */
function detectDynamicLotColumns(headerRow) {
    const cols = headerRow.map(h => str(h));
    const lotCols = [];
    const seenKeys = new Set();

    const EXCLUDE_RE = /^(lot\s*(no\.?|number|s)?|item\s*(no\.?|number|name|desc|description|code)|package\s*(no\.?|number|desc|description|type))$/i;
    const METRIC_ONLY_RE = /\b(cbm|vol\s*wt|volumetric|gross\s*wt|weight|kg|auth|authorization)\b/i;
    const LOT_HEADER_RE = /^(lot|package|pkg|item)\s*#?\s*(?:no\.?\s*)?[a-z0-9][a-z0-9-]*/i;

    for (let i = 0; i < cols.length; i++) {
        const raw = cols[i];
        if (!raw) continue;
        if (EXCLUDE_RE.test(raw)) continue;
        if (METRIC_ONLY_RE.test(raw)) continue;
        if (!LOT_HEADER_RE.test(raw)) continue;

        const key = normalizeLotKey(raw);
        if (!key || seenKeys.has(key)) continue;

        // Check if next column is a paired carton/qty column (classic SME Raw Data layout: [Lot 2 code] [Carton] [CBM] [Vol Wt] [Gross Wt])
        const next1 = str(cols[i + 1] || '').toUpperCase();
        const next2 = str(cols[i + 2] || '').toUpperCase();
        const next3 = str(cols[i + 3] || '').toUpperCase();
        const next4 = str(cols[i + 4] || '').toUpperCase();
        const hasPairedCarton = /^(CARTON|CARTONS|QTY|QUANTITY|BOXES|CTN|CTNS)$/.test(next1);

        // Extract optional description from header e.g. "LOT 1 - Science" or "LOT 5 (Textbooks)"
        const descMatch = raw.match(/^(?:lot|package|pkg|item)\s*#?\s*(?:no\.?\s*)?[a-z0-9-]+\s*[-:(]\s*([^)]+)/i);
        const description = descMatch ? descMatch[1].trim() : '';

        seenKeys.add(key);
        lotCols.push({
            key,
            label: key,
            rawHeader: raw,
            description,
            index: i,
            cartonIndex: hasPairedCarton ? i + 1 : i,
            codeIndex: hasPairedCarton ? i : -1,
            cbmIndex: hasPairedCarton && next2.includes('CBM') ? i + 2 : -1,
            volWtIndex: hasPairedCarton && (next3.includes('VOL') || next3.includes('WT')) ? i + 3 : -1,
            grossWtIndex: hasPairedCarton && (next4.includes('GROSS') || next4.includes('WT')) ? i + 4 : -1
        });
    }

    return lotCols;
}

function extractRowLotAllocations(row, lotCols) {
    const allocations = {};
    const metrics = {};
    for (const lc of lotCols) {
        const rawVal = row[lc.cartonIndex];
        const codeVal = lc.codeIndex !== -1 ? str(row[lc.codeIndex]) : '';
        if (rawVal !== undefined && rawVal !== null && String(rawVal).trim() !== '') {
            const parsed = num(rawVal, NaN);
            if (Number.isFinite(parsed)) {
                const qty = Math.round(parsed);
                if (qty > 0) allocations[lc.key] = qty;
            } else {
                const s = str(rawVal);
                if (s && s !== '`' && s !== '-' && s.toLowerCase() !== 'none' && s.toLowerCase() !== 'n/a' && s.toLowerCase() !== 'no') {
                    // Non-numeric marker in a regional status sheet (e.g. "OK", "✓", "DONE", "YES")
                    allocations[lc.key] = 1;
                }
            }
        } else if (codeVal) {
            allocations[lc.key] = 1;
        }

        if (lc.cbmIndex !== -1 || lc.grossWtIndex !== -1) {
            metrics[lc.key] = {
                code: codeVal,
                carton: Number(allocations[lc.key] || 0),
                cbm: lc.cbmIndex !== -1 ? num(row[lc.cbmIndex], 0) : 0,
                vol_wt: lc.volWtIndex !== -1 ? num(row[lc.volWtIndex], 0) : 0,
                gross_wt: lc.grossWtIndex !== -1 ? num(row[lc.grossWtIndex], 0) : 0
            };
        }
    }
    return { allocations, metrics };
}

export function locateDefaultExcel() {
    const candidates = [
        path.join(ROOT_DIR, 'deped_schools.xlsx'),
        path.resolve(ROOT_DIR, '..', 'deped_schools.xlsx'),
        '/home/asshlenelinux/deped_schools.xlsx'
    ];
    for (const c of candidates) {
        if (fs.existsSync(c)) return c;
    }
    return null;
}

export async function importWorkbookBuffer(bufferOrPath, projectId = 1, projectMeta = null) {
    const t0 = Date.now();
    const pid = Number(projectId || 1);
    const project = projectMeta || await db.get('SELECT * FROM projects WHERE id = ?', [pid]);
    const defaultContractNo = project?.contract_no || '';

    const rawBuf = typeof bufferOrPath === 'string' ? fs.readFileSync(bufferOrPath) : bufferOrPath;
    const wb = XLSX.read(rawBuf, { type: 'buffer', cellDates: false });

    const sheetNames = wb.SheetNames || [];
    console.log(`[Excel] Project #${pid} (${project?.code || 'DEFAULT'}): Parsing workbook with sheets: ${sheetNames.join(', ')}`);

    const isMetaSheet = (name) => {
        const lower = String(name || '').trim().toLowerCase();
        return /^(summary(\s*\(.*\))?|items?\s*summary|item\s*parameters|raw\s*item\s*list|item\s*list|legend|instructions|readme|overview|dashboard)$/i.test(lower);
    };
    const detectedLotMeta = new Map(); // lotKey -> { key, label, description }

    const registerLotDef = (key, description = '') => {
        const norm = normalizeLotKey(key);
        if (!norm) return;
        const prev = detectedLotMeta.get(norm);
        if (!prev) {
            detectedLotMeta.set(norm, { key: norm, label: norm, description: description || '' });
        } else if (!prev.description && description) {
            prev.description = description;
        }
    };

    // 1. Dynamically detect & parse ALL Regional / Flat Sheets (dynamic regions AND dynamic lot columns!)
    const regionalStatusMap = new Map(); // school_id -> status + fallback school fields + dynamic lot allocations
    const rawDataSheetName = sheetNames.find(n => /^raw\s*data$/i.test(n.trim())) || null;

    for (const sheetName of sheetNames) {
        if (isMetaSheet(sheetName) || sheetName === rawDataSheetName) continue;

        const ws = wb.Sheets[sheetName];
        if (!ws) continue;
        const rows = XLSX.utils.sheet_to_json(ws, { header: 1, defval: '' });
        if (rows.length < 2) continue;

        const headerIdx = findHeaderRowIndex(rows);
        if (headerIdx === -1) continue;

        const header = rows[headerIdx];
        const colMap = detectColumnMap(header);
        if (colMap.school_id === -1) continue;

        const dynamicLotCols = detectDynamicLotColumns(header);
        for (const lc of dynamicLotCols) registerLotDef(lc.key, lc.description);

        const sheetRegionName = normalizeRegionName(sheetName);

        for (let i = headerIdx + 1; i < rows.length; i++) {
            const r = rows[i];
            const sid = str(r[colMap.school_id]);
            if (!sid || /^school\s*id$/i.test(sid) || /^total$/i.test(sid)) continue;

            const rowRegion = colMap.region !== -1 && str(r[colMap.region])
                ? normalizeRegionName(str(r[colMap.region]))
                : sheetRegionName;
            const sname = colMap.school_name !== -1 ? str(r[colMap.school_name]) : '';
            const division = colMap.division !== -1 ? str(r[colMap.division]) : '';
            const municipality = colMap.municipality !== -1 ? str(r[colMap.municipality]) : '';
            const address = colMap.address !== -1 ? str(r[colMap.address]) : '';
            const rawStatus = colMap.delivery_status !== -1 ? str(r[colMap.delivery_status]) : '';

            const recRemarks = colMap.remarks !== -1 ? str(r[colMap.remarks]) : '';
            const recAuth = colMap.authorization !== -1 ? str(r[colMap.authorization]) : '';

            const { allocations } = extractRowLotAllocations(r, dynamicLotCols);
            const sumAllocCartons = Object.values(allocations).reduce((s, v) => s + (Number.isFinite(Number(v)) ? Number(v) : 0), 0);
            const explicitTotalCartons = colMap.total_cartons !== -1 ? Math.round(num(r[colMap.total_cartons])) : 0;

            // Preserve legacy auth strings for SME 2 regional sheets if present
            const lot2Col = dynamicLotCols.find(c => c.key === 'LOT 2');
            const lot7Col = dynamicLotCols.find(c => c.key === 'LOT 7');
            const lot9Col = dynamicLotCols.find(c => c.key === 'LOT 9');
            const lot11Col = dynamicLotCols.find(c => c.key === 'LOT 11');

            regionalStatusMap.set(sid, {
                sheet_region: rowRegion || 'Unassigned',
                school_name: sname,
                division: division || 'Unknown Division',
                municipality: municipality || 'Unknown Municipality',
                complete_address: address,
                contract_no: colMap.contract_no !== -1 ? str(r[colMap.contract_no]) : '',
                lot_no: colMap.lot_no !== -1 ? str(r[colMap.lot_no]) : '',
                lot_allocations: allocations,
                total_cartons: explicitTotalCartons || sumAllocCartons,
                warehouse: colMap.warehouse !== -1 ? str(r[colMap.warehouse]) : '',
                contact_person: colMap.contact_person !== -1 ? str(r[colMap.contact_person]) : '',
                contact_position: colMap.contact_position !== -1 ? str(r[colMap.contact_position]) : '',
                contact_email: colMap.contact_email !== -1 ? str(r[colMap.contact_email]) : '',
                contact_number: colMap.contact_number !== -1 ? str(r[colMap.contact_number]) : '',
                latitude: colMap.latitude !== -1 ? num(r[colMap.latitude], 0) : 0,
                longitude: colMap.longitude !== -1 ? num(r[colMap.longitude], 0) : 0,
                received_by: colMap.received_by !== -1 ? str(r[colMap.received_by]) : '',
                date_received: colMap.date_received !== -1 ? excelSerialToDateString(r[colMap.date_received]) : '',
                received_position: colMap.received_position !== -1 ? str(r[colMap.received_position]) : '',
                received_contact: colMap.received_contact !== -1 ? str(r[colMap.received_contact]) : '',
                lot2_auth: lot2Col ? str(r[lot2Col.index]) : '',
                lot7_auth: lot7Col ? str(r[lot7Col.index]) : '',
                lot9_auth: lot9Col ? str(r[lot9Col.index]) : '',
                lot11_auth: lot11Col ? str(r[lot11Col.index]) : '',
                delivery_status: normalizeStatusVal(rawStatus),
                remarks: recRemarks === '`' ? '' : recRemarks,
                authorization: recAuth === '`' ? '' : recAuth
            });
        }
    }

    // 2. Parse Raw Data sheet (if present) using Dynamic Lot Column Scanner
    const parsedSchools = [];
    const seenIds = new Set();

    if (rawDataSheetName && wb.Sheets[rawDataSheetName]) {
        const rows = XLSX.utils.sheet_to_json(wb.Sheets[rawDataSheetName], { header: 1, defval: '' });
        const headerIdx = Math.max(0, findHeaderRowIndex(rows));
        const header = rows[headerIdx] || [];
        const upperHeader = header.map(h => str(h).toUpperCase());
        const isClassicSmeLayout = upperHeader.length >= 26 && (upperHeader[27] || '').includes('REGION');
        const colMap = detectColumnMap(header);
        const dynamicLotCols = detectDynamicLotColumns(header);
        for (const lc of dynamicLotCols) registerLotDef(lc.key, lc.description);

        for (let i = headerIdx + 1; i < rows.length; i++) {
            const r = rows[i];
            const sid = isClassicSmeLayout ? str(r[1]) : (colMap.school_id !== -1 ? str(r[colMap.school_id]) : str(r[1]));
            const sname = isClassicSmeLayout ? str(r[2]) : (colMap.school_name !== -1 ? str(r[colMap.school_name]) : str(r[2]));
            if (!sid || !sname) continue;

            const regStatus = regionalStatusMap.get(sid);
            const rawRegion = isClassicSmeLayout
                ? str(r[27])
                : (colMap.region !== -1 ? str(r[colMap.region]) : '');
            const region = normalizeRegionName(rawRegion || regStatus?.sheet_region || 'Unassigned');
            const division = (isClassicSmeLayout ? str(r[26]) : (colMap.division !== -1 ? str(r[colMap.division]) : '')) || regStatus?.division || 'Unknown Division';
            const municipality = (isClassicSmeLayout ? str(r[25]) : (colMap.municipality !== -1 ? str(r[colMap.municipality]) : '')) || regStatus?.municipality || 'Unknown Municipality';
            const address = (isClassicSmeLayout ? str(r[3]) : (colMap.address !== -1 ? str(r[colMap.address]) : '')) || regStatus?.complete_address || `${municipality}, ${division}, ${region}`;

            const { allocations, metrics } = extractRowLotAllocations(r, dynamicLotCols);
            const mergedAlloc = Object.keys(allocations).length > 0 ? allocations : (regStatus?.lot_allocations || {});
            const sumAllocCartons = Object.values(mergedAlloc).reduce((s, v) => s + (Number.isFinite(Number(v)) ? Number(v) : 0), 0);

            // Populate legacy lot2/9/11 numeric metric columns ONLY if those specific lots exist in this sheet
            const m2 = metrics['LOT 2'] || { code: '', carton: Number(mergedAlloc['LOT 2'] || 0), cbm: 0, vol_wt: 0, gross_wt: 0 };
            const m9 = metrics['LOT 9'] || { code: '', carton: Number(mergedAlloc['LOT 9'] || 0), cbm: 0, vol_wt: 0, gross_wt: 0 };
            const m11 = metrics['LOT 11'] || { code: '', carton: Number(mergedAlloc['LOT 11'] || 0), cbm: 0, vol_wt: 0, gross_wt: 0 };

            const explicitTotal = isClassicSmeLayout
                ? Math.round(num(r[23]))
                : (colMap.total_cartons !== -1 ? Math.round(num(r[colMap.total_cartons])) : 0);
            const totalCartons = explicitTotal || sumAllocCartons || (regStatus?.total_cartons || 0);

            const rawLat = colMap.latitude !== -1 ? num(r[colMap.latitude], 0) : 0;
            const rawLng = colMap.longitude !== -1 ? num(r[colMap.longitude], 0) : 0;
            const [compLat, compLng, alt] = computeCoords(sid, region, municipality);
            const lat = rawLat !== 0 ? rawLat : compLat;
            const lng = rawLng !== 0 ? rawLng : compLng;

            const rowContract = (!isClassicSmeLayout && colMap.contract_no !== -1 && str(r[colMap.contract_no]))
                ? str(r[colMap.contract_no])
                : (regStatus?.contract_no || defaultContractNo);

            const explicitLotText = (!isClassicSmeLayout && colMap.lot_no !== -1) ? str(r[colMap.lot_no]) : (regStatus?.lot_no || '');
            const assignedLabel = formatDynamicAssignedLots(mergedAlloc, explicitLotText);

            parsedSchools.push({
                project_id: pid,
                school_id: sid,
                school_name: sname,
                region,
                division,
                municipality,
                barangay: colMap.barangay !== -1 && str(r[colMap.barangay]) ? str(r[colMap.barangay]) : 'Poblacion',
                complete_address: address,
                latitude: lat,
                longitude: lng,
                altitude_m: alt,
                contract_no: rowContract,
                lot_no: assignedLabel,
                lot_allocations: JSON.stringify(mergedAlloc),
                assigned_lots_label: assignedLabel,
                lot2_code: m2.code,
                lot2_carton: m2.carton,
                lot2_cbm: m2.cbm,
                lot2_vol_wt: m2.vol_wt,
                lot2_gross_wt: m2.gross_wt,
                lot9_code: m9.code,
                lot9_carton: m9.carton,
                lot9_cbm: m9.cbm,
                lot9_vol_wt: m9.vol_wt,
                lot9_gross_wt: m9.gross_wt,
                lot11_code: m11.code,
                lot11_carton: m11.carton,
                lot11_cbm: m11.cbm,
                lot11_vol_wt: m11.vol_wt,
                lot11_gross_wt: m11.gross_wt,
                total_cartons: totalCartons,
                warehouse: (isClassicSmeLayout ? str(r[24]) : (colMap.warehouse !== -1 ? str(r[colMap.warehouse]) : '')) || 'Cebu Hub',
                contact_person: (isClassicSmeLayout ? str(r[4]) : (colMap.contact_person !== -1 ? str(r[colMap.contact_person]) : '')) || regStatus?.contact_person || 'Property Custodian',
                contact_position: (isClassicSmeLayout ? str(r[5]) : (colMap.contact_position !== -1 ? str(r[colMap.contact_position]) : '')) || regStatus?.contact_position || 'Property Custodian',
                contact_email: (isClassicSmeLayout ? str(r[6]) : (colMap.contact_email !== -1 ? str(r[colMap.contact_email]) : '')) || regStatus?.contact_email || `${sid}@deped.gov.ph`,
                contact_number: (isClassicSmeLayout ? str(r[7]) : (colMap.contact_number !== -1 ? str(r[colMap.contact_number]) : '')) || regStatus?.contact_number || '',
                delivery_status: regStatus ? regStatus.delivery_status : (colMap.delivery_status !== -1 ? normalizeStatusVal(r[colMap.delivery_status]) : 'Pending'),
                received_by: regStatus?.received_by || (colMap.received_by !== -1 ? str(r[colMap.received_by]) : ''),
                date_received: regStatus?.date_received || (colMap.date_received !== -1 ? excelSerialToDateString(r[colMap.date_received]) : ''),
                received_position: regStatus?.received_position || (colMap.received_position !== -1 ? str(r[colMap.received_position]) : ''),
                received_contact: regStatus?.received_contact || (colMap.received_contact !== -1 ? str(r[colMap.received_contact]) : ''),
                lot2_auth: regStatus?.lot2_auth || '',
                lot7_auth: regStatus?.lot7_auth || '',
                lot9_auth: regStatus?.lot9_auth || '',
                lot11_auth: regStatus?.lot11_auth || '',
                remarks: regStatus?.remarks || (colMap.remarks !== -1 ? str(r[colMap.remarks]) : '') || 'Not yet delivered',
                authorization: regStatus?.authorization || (colMap.authorization !== -1 ? str(r[colMap.authorization]) : ''),
                in_target_region: 1
            });
            seenIds.add(sid);
        }
    }

    // Include any schools present in regional / flat sheets that were NOT in Raw Data
    for (const [sid, st] of regionalStatusMap.entries()) {
        if (seenIds.has(sid)) continue;
        if (!st.school_name) continue;
        const region = normalizeRegionName(st.sheet_region || 'Unassigned');
        const [compLat, compLng, alt] = computeCoords(sid, region, st.municipality || '');
        const lat = st.latitude !== 0 ? st.latitude : compLat;
        const lng = st.longitude !== 0 ? st.longitude : compLng;
        const alloc = st.lot_allocations || {};
        const assignedLabel = formatDynamicAssignedLots(alloc, st.lot_no || '');

        parsedSchools.push({
            project_id: pid,
            school_id: sid,
            school_name: st.school_name,
            region,
            division: st.division || 'Unknown Division',
            municipality: st.municipality || 'Unknown Municipality',
            barangay: 'Poblacion',
            complete_address: st.complete_address || `${st.municipality || ''}, ${st.division || ''}, ${region}`.replace(/^,\s*/, ''),
            latitude: lat,
            longitude: lng,
            altitude_m: alt,
            contract_no: st.contract_no || defaultContractNo,
            lot_no: assignedLabel,
            lot_allocations: JSON.stringify(alloc),
            assigned_lots_label: assignedLabel,
            lot2_code: '',
            lot2_carton: Number(alloc['LOT 2'] || 0), lot2_cbm: 0, lot2_vol_wt: 0, lot2_gross_wt: 0,
            lot9_code: '',
            lot9_carton: Number(alloc['LOT 9'] || 0), lot9_cbm: 0, lot9_vol_wt: 0, lot9_gross_wt: 0,
            lot11_code: '',
            lot11_carton: Number(alloc['LOT 11'] || 0), lot11_cbm: 0, lot11_vol_wt: 0, lot11_gross_wt: 0,
            total_cartons: st.total_cartons || 0,
            warehouse: st.warehouse || 'GKE Central Hub',
            contact_person: st.contact_person || st.received_by || 'Property Custodian',
            contact_position: st.contact_position || st.received_position || 'Property Custodian',
            contact_email: st.contact_email || `${sid}@deped.gov.ph`,
            contact_number: st.contact_number || st.received_contact || '',
            delivery_status: st.delivery_status || 'Pending',
            received_by: st.received_by || '',
            date_received: st.date_received || '',
            received_position: st.received_position || '',
            received_contact: st.received_contact || '',
            lot2_auth: st.lot2_auth || '',
            lot7_auth: st.lot7_auth || '',
            lot9_auth: st.lot9_auth || '',
            lot11_auth: st.lot11_auth || '',
            remarks: st.remarks || (st.delivery_status === 'Done' ? 'Delivered' : 'Not yet delivered'),
            authorization: st.authorization || '',
            in_target_region: 1
        });
        seenIds.add(sid);
    }

    // 3. Parse Item Checklists from Item Parameters & Raw Item list (also registering custom lot definitions!)
    const checklistItems = [];
    const paramWs = wb.Sheets['Item Parameters'];
    if (paramWs) {
        const rows = XLSX.utils.sheet_to_json(paramWs, { header: 1, defval: '' });
        for (let i = 2; i < rows.length; i++) {
            const r = rows[i];
            const keyStage = str(r[1]);
            const lotNo = str(r[2]);
            const itemNo = str(r[3]);
            const itemName = str(r[4]);
            if (!lotNo || !itemName || /^lot/i.test(lotNo) || /^total/i.test(keyStage)) continue;
            const normLot = normalizeLotKey(`LOT ${lotNo.replace(/lot\s*/i, '')}`);
            registerLotDef(normLot, keyStage || itemName);
            checklistItems.push({
                project_id: pid,
                source_sheet: 'Item Parameters',
                lot_no: normLot,
                item_no: itemNo,
                key_stage: keyStage,
                item_name: itemName,
                unit: 'set/pc',
                qty_g1_g3: 0,
                qty_g4_g6: 0,
                qty_shs_core: 0,
                qty_shs_stem: 0,
                total_qty: Math.round(num(r[6])),
                pcs_per_inner_box: Math.round(num(r[5])),
                inner_box_qty: Math.round(num(r[6])),
                total_carton: Math.round(num(r[7])),
                dimensions_cm: str(r[8]),
                cbm_per_carton: num(r[9]),
                total_cbm: num(r[10]),
                vol_wt_per_carton: num(r[11]),
                total_vol_wt: num(r[12]),
                gross_wt_kg: num(r[13]),
                total_gross_wt_kg: num(r[14]),
                remarks: str(r[15])
            });
        }
    }

    const rawItemWs = wb.Sheets['Raw Item list'];
    if (rawItemWs) {
        const rows = XLSX.utils.sheet_to_json(rawItemWs, { header: 1, defval: '' });
        for (let i = 10; i < rows.length; i++) {
            const r = rows[i];
            const lotNo = str(r[1]);
            const itemNo = str(r[2]);
            const itemName = str(r[3]);
            if (!lotNo || !itemName || /^lot/i.test(lotNo)) continue;
            const normLot = normalizeLotKey(`LOT ${lotNo.replace(/lot\s*/i, '')}`);
            registerLotDef(normLot, itemName);
            checklistItems.push({
                project_id: pid,
                source_sheet: 'Raw Item list',
                lot_no: normLot,
                item_no: itemNo,
                key_stage: 'All Key Stages',
                item_name: itemName,
                unit: str(r[4]) || 'pc',
                qty_g1_g3: Math.round(num(r[5])),
                qty_g4_g6: Math.round(num(r[6])),
                qty_shs_core: Math.round(num(r[7])),
                qty_shs_stem: Math.round(num(r[8])),
                total_qty: Math.round(num(r[9])),
                pcs_per_inner_box: 0,
                inner_box_qty: 0,
                total_carton: 0,
                dimensions_cm: '',
                cbm_per_carton: 0,
                total_cbm: 0,
                vol_wt_per_carton: 0,
                total_vol_wt: 0,
                gross_wt_kg: num(r[10]),
                total_gross_wt_kg: 0,
                remarks: ''
            });
        }
    }

    // Build sorted project lot_schema (merging with any previously registered lots for this project only)
    const existingSchema = parseJsonSafe(project?.lot_schema, []);
    const schemaMap = new Map();
    if (Array.isArray(existingSchema)) {
        for (const item of existingSchema) {
            if (item?.key) schemaMap.set(normalizeLotKey(item.key), { key: normalizeLotKey(item.key), label: item.label || normalizeLotKey(item.key), description: item.description || '' });
        }
    }
    for (const [k, def] of detectedLotMeta.entries()) {
        const prev = schemaMap.get(k);
        schemaMap.set(k, {
            key: k,
            label: def.label || k,
            description: def.description || prev?.description || `${project?.cargo_type || 'Contract'} — ${k}`
        });
    }
    const orderedKeys = sortLotKeys(Array.from(schemaMap.keys()));
    const finalLotSchema = orderedKeys.map(k => schemaMap.get(k));

    // 4. Bulk Upsert into Database scoped to project_id
    let schoolsUpserted = 0;
    let statusUpdated = 0;
    const detectedRegions = sortRegionNames(parsedSchools.map(s => s.region));

    if (db.dialect === 'sqlite') {
        const sqlite = db.sqlite;
        sqlite.exec('BEGIN TRANSACTION');
        try {
            if (parsedSchools.length > 0) {
                const upsertStmt = sqlite.prepare(`
                    INSERT INTO schools (
                        project_id, school_id, school_name, region, division, municipality, barangay, complete_address,
                        latitude, longitude, altitude_m, contract_no, lot_no, lot_allocations, assigned_lots_label,
                        contact_person, contact_position, contact_number, contact_email,
                        lot2_code, lot2_carton, lot2_cbm, lot2_vol_wt, lot2_gross_wt,
                        lot9_code, lot9_carton, lot9_cbm, lot9_vol_wt, lot9_gross_wt,
                        lot11_code, lot11_carton, lot11_cbm, lot11_vol_wt, lot11_gross_wt,
                        total_cartons, warehouse, delivery_status,
                        received_by, date_received, received_position, received_contact,
                        lot2_auth, lot7_auth, lot9_auth, lot11_auth, remarks, "authorization", in_target_region
                    ) VALUES (
                        ?, ?, ?, ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?, ?, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?, ?, ?, ?, ?
                    )
                    ON CONFLICT(project_id, school_id) DO UPDATE SET
                        school_name = excluded.school_name,
                        region = excluded.region,
                        division = excluded.division,
                        municipality = excluded.municipality,
                        complete_address = excluded.complete_address,
                        latitude = CASE WHEN schools.pin_verified = 1 THEN schools.latitude ELSE excluded.latitude END,
                        longitude = CASE WHEN schools.pin_verified = 1 THEN schools.longitude ELSE excluded.longitude END,
                        contract_no = CASE WHEN excluded.contract_no != '' THEN excluded.contract_no ELSE schools.contract_no END,
                        lot_no = excluded.lot_no,
                        lot_allocations = excluded.lot_allocations,
                        assigned_lots_label = excluded.assigned_lots_label,
                        contact_person = CASE WHEN excluded.contact_person != '' THEN excluded.contact_person ELSE schools.contact_person END,
                        contact_position = CASE WHEN excluded.contact_position != '' THEN excluded.contact_position ELSE schools.contact_position END,
                        contact_number = CASE WHEN excluded.contact_number != '' THEN excluded.contact_number ELSE schools.contact_number END,
                        contact_email = CASE WHEN excluded.contact_email != '' THEN excluded.contact_email ELSE schools.contact_email END,
                        lot2_code = excluded.lot2_code, lot2_carton = excluded.lot2_carton, lot2_cbm = excluded.lot2_cbm, lot2_vol_wt = excluded.lot2_vol_wt, lot2_gross_wt = excluded.lot2_gross_wt,
                        lot9_code = excluded.lot9_code, lot9_carton = excluded.lot9_carton, lot9_cbm = excluded.lot9_cbm, lot9_vol_wt = excluded.lot9_vol_wt, lot9_gross_wt = excluded.lot9_gross_wt,
                        lot11_code = excluded.lot11_code, lot11_carton = excluded.lot11_carton, lot11_cbm = excluded.lot11_cbm, lot11_vol_wt = excluded.lot11_vol_wt, lot11_gross_wt = excluded.lot11_gross_wt,
                        total_cartons = excluded.total_cartons,
                        warehouse = excluded.warehouse,
                        delivery_status = excluded.delivery_status,
                        received_by = CASE WHEN excluded.received_by != '' THEN excluded.received_by ELSE schools.received_by END,
                        date_received = CASE WHEN excluded.date_received != '' THEN excluded.date_received ELSE schools.date_received END,
                        received_position = CASE WHEN excluded.received_position != '' THEN excluded.received_position ELSE schools.received_position END,
                        received_contact = CASE WHEN excluded.received_contact != '' THEN excluded.received_contact ELSE schools.received_contact END,
                        lot2_auth = CASE WHEN excluded.lot2_auth != '' THEN excluded.lot2_auth ELSE schools.lot2_auth END,
                        lot7_auth = CASE WHEN excluded.lot7_auth != '' THEN excluded.lot7_auth ELSE schools.lot7_auth END,
                        lot9_auth = CASE WHEN excluded.lot9_auth != '' THEN excluded.lot9_auth ELSE schools.lot9_auth END,
                        lot11_auth = CASE WHEN excluded.lot11_auth != '' THEN excluded.lot11_auth ELSE schools.lot11_auth END,
                        remarks = excluded.remarks,
                        "authorization" = CASE WHEN excluded."authorization" != '' THEN excluded."authorization" ELSE COALESCE(schools."authorization", '') END,
                        in_target_region = 1
                `);

                for (const s of parsedSchools) {
                    upsertStmt.run(
                        s.project_id, s.school_id, s.school_name, s.region, s.division, s.municipality, s.barangay, s.complete_address,
                        s.latitude, s.longitude, s.altitude_m, s.contract_no, s.lot_no, s.lot_allocations, s.assigned_lots_label,
                        s.contact_person, s.contact_position, s.contact_number, s.contact_email,
                        s.lot2_code, s.lot2_carton, s.lot2_cbm, s.lot2_vol_wt, s.lot2_gross_wt,
                        s.lot9_code, s.lot9_carton, s.lot9_cbm, s.lot9_vol_wt, s.lot9_gross_wt,
                        s.lot11_code, s.lot11_carton, s.lot11_cbm, s.lot11_vol_wt, s.lot11_gross_wt,
                        s.total_cartons, s.warehouse, s.delivery_status,
                        s.received_by, s.date_received, s.received_position, s.received_contact,
                        s.lot2_auth, s.lot7_auth, s.lot9_auth, s.lot11_auth, s.remarks, s.authorization, s.in_target_region
                    );
                    schoolsUpserted++;
                }
            } else if (regionalStatusMap.size > 0) {
                const updateStmt = sqlite.prepare(`
                    UPDATE schools SET
                        delivery_status = ?,
                        received_by = ?,
                        date_received = ?,
                        received_position = ?,
                        received_contact = ?,
                        lot2_auth = ?,
                        lot7_auth = ?,
                        lot9_auth = ?,
                        lot11_auth = ?,
                        remarks = ?,
                        "authorization" = ?
                    WHERE project_id = ? AND school_id = ?
                `);
                for (const [sid, st] of regionalStatusMap.entries()) {
                    const r = updateStmt.run(
                        st.delivery_status, st.received_by, st.date_received, st.received_position, st.received_contact,
                        st.lot2_auth, st.lot7_auth, st.lot9_auth, st.lot11_auth, st.remarks, st.authorization || '', pid, sid
                    );
                    if (r.changes > 0) statusUpdated++;
                }
            }

            if (checklistItems.length > 0) {
                sqlite.prepare('DELETE FROM item_checklists WHERE project_id = ?').run(pid);
                const itemStmt = sqlite.prepare(`
                    INSERT INTO item_checklists (
                        project_id, source_sheet, lot_no, item_no, key_stage, item_name, unit,
                        qty_g1_g3, qty_g4_g6, qty_shs_core, qty_shs_stem, total_qty,
                        pcs_per_inner_box, inner_box_qty, total_carton, dimensions_cm,
                        cbm_per_carton, total_cbm, vol_wt_per_carton, total_vol_wt,
                        gross_wt_kg, total_gross_wt_kg, remarks
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                `);
                for (const it of checklistItems) {
                    itemStmt.run(
                        it.project_id, it.source_sheet, it.lot_no, it.item_no, it.key_stage, it.item_name, it.unit,
                        it.qty_g1_g3, it.qty_g4_g6, it.qty_shs_core, it.qty_shs_stem, it.total_qty,
                        it.pcs_per_inner_box, it.inner_box_qty, it.total_carton, it.dimensions_cm,
                        it.cbm_per_carton, it.total_cbm, it.vol_wt_per_carton, it.total_vol_wt,
                        it.gross_wt_kg, it.total_gross_wt_kg, it.remarks
                    );
                }
            }

            if (finalLotSchema.length > 0) {
                sqlite.prepare('UPDATE projects SET lot_schema = ? WHERE id = ?').run(JSON.stringify(finalLotSchema), pid);
            }

            sqlite.exec('COMMIT');
        } catch (err) {
            sqlite.exec('ROLLBACK');
            throw err;
        }
    } else if (db.dialect === 'postgres') {
        const dedupedSchools = Array.from(
            new Map(parsedSchools.map(s => [s.school_id, s])).values()
        );
        const client = await db.pgPool.connect();
        try {
            await client.query('BEGIN');
            if (dedupedSchools.length > 0) {
                const cols = [
                    'project_id', 'school_id', 'school_name', 'region', 'division', 'municipality', 'barangay', 'complete_address',
                    'latitude', 'longitude', 'altitude_m', 'contract_no', 'lot_no', 'lot_allocations', 'assigned_lots_label',
                    'contact_person', 'contact_position', 'contact_number', 'contact_email',
                    'lot2_code', 'lot2_carton', 'lot2_cbm', 'lot2_vol_wt', 'lot2_gross_wt',
                    'lot9_code', 'lot9_carton', 'lot9_cbm', 'lot9_vol_wt', 'lot9_gross_wt',
                    'lot11_code', 'lot11_carton', 'lot11_cbm', 'lot11_vol_wt', 'lot11_gross_wt',
                    'total_cartons', 'warehouse', 'delivery_status',
                    'received_by', 'date_received', 'received_position', 'received_contact',
                    'lot2_auth', 'lot7_auth', 'lot9_auth', 'lot11_auth', 'remarks', '"authorization"', 'in_target_region'
                ];
                const BATCH_SIZE = 200;
                for (let i = 0; i < dedupedSchools.length; i += BATCH_SIZE) {
                    const batch = dedupedSchools.slice(i, i + BATCH_SIZE);
                    const values = [];
                    const tuples = [];
                    let pIdx = 1;
                    for (const s of batch) {
                        const rowVals = [
                            s.project_id, s.school_id, s.school_name, s.region, s.division, s.municipality, s.barangay, s.complete_address,
                            s.latitude, s.longitude, s.altitude_m, s.contract_no, s.lot_no, s.lot_allocations, s.assigned_lots_label,
                            s.contact_person, s.contact_position, s.contact_number, s.contact_email,
                            s.lot2_code, s.lot2_carton, s.lot2_cbm, s.lot2_vol_wt, s.lot2_gross_wt,
                            s.lot9_code, s.lot9_carton, s.lot9_cbm, s.lot9_vol_wt, s.lot9_gross_wt,
                            s.lot11_code, s.lot11_carton, s.lot11_cbm, s.lot11_vol_wt, s.lot11_gross_wt,
                            s.total_cartons, s.warehouse, s.delivery_status,
                            s.received_by, s.date_received, s.received_position, s.received_contact,
                            s.lot2_auth, s.lot7_auth, s.lot9_auth, s.lot11_auth, s.remarks, s.authorization || '', s.in_target_region
                        ];
                        const placeholders = rowVals.map(() => `$${pIdx++}`);
                        tuples.push(`(${placeholders.join(', ')})`);
                        values.push(...rowVals);
                    }
                    await client.query(
                        `INSERT INTO schools (${cols.join(', ')})
                         VALUES ${tuples.join(', ')}
                         ON CONFLICT (project_id, school_id) DO UPDATE SET
                            school_name = EXCLUDED.school_name,
                            region = EXCLUDED.region,
                            division = EXCLUDED.division,
                            municipality = EXCLUDED.municipality,
                            complete_address = EXCLUDED.complete_address,
                            latitude = CASE WHEN schools.pin_verified = 1 THEN schools.latitude ELSE EXCLUDED.latitude END,
                            longitude = CASE WHEN schools.pin_verified = 1 THEN schools.longitude ELSE EXCLUDED.longitude END,
                            contract_no = CASE WHEN EXCLUDED.contract_no != '' THEN EXCLUDED.contract_no ELSE schools.contract_no END,
                            lot_no = EXCLUDED.lot_no,
                            lot_allocations = EXCLUDED.lot_allocations,
                            assigned_lots_label = EXCLUDED.assigned_lots_label,
                            contact_person = CASE WHEN EXCLUDED.contact_person != '' THEN EXCLUDED.contact_person ELSE schools.contact_person END,
                            contact_position = CASE WHEN EXCLUDED.contact_position != '' THEN EXCLUDED.contact_position ELSE schools.contact_position END,
                            contact_number = CASE WHEN EXCLUDED.contact_number != '' THEN EXCLUDED.contact_number ELSE schools.contact_number END,
                            contact_email = CASE WHEN EXCLUDED.contact_email != '' THEN EXCLUDED.contact_email ELSE schools.contact_email END,
                            lot2_code = EXCLUDED.lot2_code, lot2_carton = EXCLUDED.lot2_carton, lot2_cbm = EXCLUDED.lot2_cbm, lot2_vol_wt = EXCLUDED.lot2_vol_wt, lot2_gross_wt = EXCLUDED.lot2_gross_wt,
                            lot9_code = EXCLUDED.lot9_code, lot9_carton = EXCLUDED.lot9_carton, lot9_cbm = EXCLUDED.lot9_cbm, lot9_vol_wt = EXCLUDED.lot9_vol_wt, lot9_gross_wt = EXCLUDED.lot9_gross_wt,
                            lot11_code = EXCLUDED.lot11_code, lot11_carton = EXCLUDED.lot11_carton, lot11_cbm = EXCLUDED.lot11_cbm, lot11_vol_wt = EXCLUDED.lot11_vol_wt, lot11_gross_wt = EXCLUDED.lot11_gross_wt,
                            total_cartons = EXCLUDED.total_cartons,
                            warehouse = EXCLUDED.warehouse,
                            delivery_status = EXCLUDED.delivery_status,
                            received_by = CASE WHEN EXCLUDED.received_by != '' THEN EXCLUDED.received_by ELSE schools.received_by END,
                            date_received = CASE WHEN EXCLUDED.date_received != '' THEN EXCLUDED.date_received ELSE schools.date_received END,
                            received_position = CASE WHEN EXCLUDED.received_position != '' THEN EXCLUDED.received_position ELSE schools.received_position END,
                            received_contact = CASE WHEN EXCLUDED.received_contact != '' THEN EXCLUDED.received_contact ELSE schools.received_contact END,
                            lot2_auth = CASE WHEN EXCLUDED.lot2_auth != '' THEN EXCLUDED.lot2_auth ELSE schools.lot2_auth END,
                            lot7_auth = CASE WHEN EXCLUDED.lot7_auth != '' THEN EXCLUDED.lot7_auth ELSE schools.lot7_auth END,
                            lot9_auth = CASE WHEN EXCLUDED.lot9_auth != '' THEN EXCLUDED.lot9_auth ELSE schools.lot9_auth END,
                            lot11_auth = CASE WHEN EXCLUDED.lot11_auth != '' THEN EXCLUDED.lot11_auth ELSE schools.lot11_auth END,
                            remarks = EXCLUDED.remarks,
                            "authorization" = CASE WHEN EXCLUDED."authorization" != '' THEN EXCLUDED."authorization" ELSE COALESCE(schools."authorization", '') END,
                            in_target_region = 1`,
                        values
                    );
                    schoolsUpserted += batch.length;
                }
            } else if (regionalStatusMap.size > 0) {
                for (const [sid, st] of regionalStatusMap.entries()) {
                    const r = await client.query(
                        `UPDATE schools SET
                            delivery_status = $1, received_by = $2, date_received = $3,
                            received_position = $4, received_contact = $5,
                            lot2_auth = $6, lot7_auth = $7, lot9_auth = $8, lot11_auth = $9,
                            remarks = $10, "authorization" = $11
                         WHERE project_id = $12 AND school_id = $13`,
                        [
                            st.delivery_status, st.received_by, st.date_received, st.received_position, st.received_contact,
                            st.lot2_auth, st.lot7_auth, st.lot9_auth, st.lot11_auth, st.remarks, st.authorization || '', pid, sid
                        ]
                    );
                    if (r.rowCount > 0) statusUpdated++;
                }
            }

            if (checklistItems.length > 0) {
                await client.query('DELETE FROM item_checklists WHERE project_id = $1', [pid]);
                const itemCols = [
                    'project_id', 'source_sheet', 'lot_no', 'item_no', 'key_stage', 'item_name', 'unit',
                    'qty_g1_g3', 'qty_g4_g6', 'qty_shs_core', 'qty_shs_stem', 'total_qty',
                    'pcs_per_inner_box', 'inner_box_qty', 'total_carton', 'dimensions_cm',
                    'cbm_per_carton', 'total_cbm', 'vol_wt_per_carton', 'total_vol_wt',
                    'gross_wt_kg', 'total_gross_wt_kg', 'remarks'
                ];
                const ITEM_BATCH = 200;
                for (let i = 0; i < checklistItems.length; i += ITEM_BATCH) {
                    const batch = checklistItems.slice(i, i + ITEM_BATCH);
                    const values = [];
                    const tuples = [];
                    let pIdx = 1;
                    for (const it of batch) {
                        const rowVals = [
                            it.project_id, it.source_sheet, it.lot_no, it.item_no, it.key_stage, it.item_name, it.unit,
                            it.qty_g1_g3, it.qty_g4_g6, it.qty_shs_core, it.qty_shs_stem, it.total_qty,
                            it.pcs_per_inner_box, it.inner_box_qty, it.total_carton, it.dimensions_cm,
                            it.cbm_per_carton, it.total_cbm, it.vol_wt_per_carton, it.total_vol_wt,
                            it.gross_wt_kg, it.total_gross_wt_kg, it.remarks
                        ];
                        const placeholders = rowVals.map(() => `$${pIdx++}`);
                        tuples.push(`(${placeholders.join(', ')})`);
                        values.push(...rowVals);
                    }
                    await client.query(
                        `INSERT INTO item_checklists (${itemCols.join(', ')}) VALUES ${tuples.join(', ')}`,
                        values
                    );
                }
            }

            if (finalLotSchema.length > 0) {
                await client.query('UPDATE projects SET lot_schema = $1 WHERE id = $2', [JSON.stringify(finalLotSchema), pid]);
            }

            await client.query('COMMIT');
        } catch (err) {
            await client.query('ROLLBACK');
            throw err;
        } finally {
            client.release();
        }
    } else {
        // Cloud MySQL upsert
        for (const s of parsedSchools) {
            const exists = await db.get('SELECT id, pin_verified FROM schools WHERE project_id = ? AND school_id = ?', [pid, s.school_id]);
            if (exists) {
                await db.run(
                    `UPDATE schools SET school_name=?, region=?, division=?, municipality=?, complete_address=?,
                     contract_no=?, lot_no=?, lot_allocations=?, assigned_lots_label=?,
                     lot2_carton=?, lot2_cbm=?, lot2_gross_wt=?, lot9_carton=?, lot9_cbm=?, lot9_gross_wt=?,
                     lot11_carton=?, lot11_cbm=?, lot11_gross_wt=?, total_cartons=?, warehouse=?,
                     delivery_status=?, received_by=?, date_received=?, received_position=?, received_contact=?,
                     lot2_auth=?, lot7_auth=?, lot9_auth=?, lot11_auth=?, remarks=?, authorization=?, in_target_region=1
                     WHERE project_id=? AND school_id=?`,
                    [
                        s.school_name, s.region, s.division, s.municipality, s.complete_address,
                        s.contract_no, s.lot_no, s.lot_allocations, s.assigned_lots_label,
                        s.lot2_carton, s.lot2_cbm, s.lot2_gross_wt, s.lot9_carton, s.lot9_cbm, s.lot9_gross_wt,
                        s.lot11_carton, s.lot11_cbm, s.lot11_gross_wt, s.total_cartons, s.warehouse,
                        s.delivery_status, s.received_by, s.date_received, s.received_position, s.received_contact,
                        s.lot2_auth, s.lot7_auth, s.lot9_auth, s.lot11_auth, s.remarks, s.authorization || '', pid, s.school_id
                    ]
                );
            } else {
                await db.run(
                    `INSERT INTO schools (
                        project_id, school_id, school_name, region, division, municipality, barangay, complete_address,
                        latitude, longitude, altitude_m, contract_no, lot_no, lot_allocations, assigned_lots_label,
                        contact_person, contact_position, contact_number, contact_email,
                        lot2_code, lot2_carton, lot2_cbm, lot2_vol_wt, lot2_gross_wt,
                        lot9_code, lot9_carton, lot9_cbm, lot9_vol_wt, lot9_gross_wt,
                        lot11_code, lot11_carton, lot11_cbm, lot11_vol_wt, lot11_gross_wt,
                        total_cartons, warehouse, delivery_status,
                        received_by, date_received, received_position, received_contact,
                        lot2_auth, lot7_auth, lot9_auth, lot11_auth, remarks, authorization, in_target_region
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                    [
                        s.project_id, s.school_id, s.school_name, s.region, s.division, s.municipality, s.barangay, s.complete_address,
                        s.latitude, s.longitude, s.altitude_m, s.contract_no, s.lot_no, s.lot_allocations, s.assigned_lots_label,
                        s.contact_person, s.contact_position, s.contact_number, s.contact_email,
                        s.lot2_code, s.lot2_carton, s.lot2_cbm, s.lot2_vol_wt, s.lot2_gross_wt,
                        s.lot9_code, s.lot9_carton, s.lot9_cbm, s.lot9_vol_wt, s.lot9_gross_wt,
                        s.lot11_code, s.lot11_carton, s.lot11_cbm, s.lot11_vol_wt, s.lot11_gross_wt,
                        s.total_cartons, s.warehouse, s.delivery_status,
                        s.received_by, s.date_received, s.received_position, s.received_contact,
                        s.lot2_auth, s.lot7_auth, s.lot9_auth, s.lot11_auth, s.remarks, s.authorization || '', s.in_target_region
                    ]
                );
            }
            schoolsUpserted++;
        }

        if (checklistItems.length > 0) {
            await db.run('DELETE FROM item_checklists WHERE project_id = ?', [pid]);
            for (const it of checklistItems) {
                await db.run(
                    `INSERT INTO item_checklists (
                        project_id, source_sheet, lot_no, item_no, key_stage, item_name, unit,
                        qty_g1_g3, qty_g4_g6, qty_shs_core, qty_shs_stem, total_qty,
                        pcs_per_inner_box, inner_box_qty, total_carton, dimensions_cm,
                        cbm_per_carton, total_cbm, vol_wt_per_carton, total_vol_wt,
                        gross_wt_kg, total_gross_wt_kg, remarks
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                    [
                        it.project_id, it.source_sheet, it.lot_no, it.item_no, it.key_stage, it.item_name, it.unit,
                        it.qty_g1_g3, it.qty_g4_g6, it.qty_shs_core, it.qty_shs_stem, it.total_qty,
                        it.pcs_per_inner_box, it.inner_box_qty, it.total_carton, it.dimensions_cm,
                        it.cbm_per_carton, it.total_cbm, it.vol_wt_per_carton, it.total_vol_wt,
                        it.gross_wt_kg, it.total_gross_wt_kg, it.remarks
                    ]
                );
            }
        }
        if (finalLotSchema.length > 0) {
            await db.run('UPDATE projects SET lot_schema = ? WHERE id = ?', [JSON.stringify(finalLotSchema), pid]);
        }
    }

    // Persist exact distinct regions for this project into projects.regions_json
    const projectRegions = await db.syncProjectRegionsJson(pid);
    const elapsedMs = Date.now() - t0;
    console.log(`[Excel] Project #${pid} import complete in ${elapsedMs}ms: ${schoolsUpserted} schools, ${projectRegions.length} regions (${projectRegions.join(', ')}), ${finalLotSchema.length} dynamic lots (${finalLotSchema.map(l => l.key).join(', ')}).`);

    return {
        projectId: pid,
        schoolsUpserted,
        regionalStatusesParsed: regionalStatusMap.size,
        statusUpdated,
        checklistItemsImported: checklistItems.length,
        detectedRegions: projectRegions,
        detectedLots: finalLotSchema,
        elapsedMs
    };
}

/**
 * Generates an Excel (.xlsx) workbook buffer scoped to projectId with:
 * - Dynamically detected regions
 * - Dynamically generated lot columns belonging ONLY to that contract/project
 */
export async function exportUpdatedWorkbookBuffer(projectId = 1, regionFilter = null) {
    const pid = Number(projectId || 1);
    const project = await db.get('SELECT * FROM projects WHERE id = ?', [pid]);
    const projectLabel = project ? `${project.name} (${project.code})` : `Project #${pid}`;
    const wb = XLSX.utils.book_new();

    const distinctRegRows = await db.query(
        `SELECT DISTINCT region FROM schools WHERE project_id = ? AND region IS NOT NULL AND region != '' ORDER BY region ASC`,
        [pid]
    );
    const projectRegions = distinctRegRows.map(r => String(r.region || '').trim()).filter(Boolean);
    const regionsToExport = regionFilter && projectRegions.includes(regionFilter)
        ? [regionFilter]
        : projectRegions;

    // Discover exact dynamic lot columns for this contract/project
    const schemaDefs = parseJsonSafe(project?.lot_schema, []);
    const lotDescMap = new Map();
    const lotKeySet = new Set();
    if (Array.isArray(schemaDefs)) {
        for (const d of schemaDefs) {
            if (d?.key) {
                const k = normalizeLotKey(d.key);
                lotKeySet.add(k);
                lotDescMap.set(k, d.description || '');
            }
        }
    }

    const divParams = [pid];
    let divWhere = 'WHERE project_id = ?';
    if (regionFilter && projectRegions.includes(regionFilter)) {
        divWhere = 'WHERE project_id = ? AND region = ?';
        divParams.push(regionFilter);
    }

    const allProjectSchools = await db.query(`SELECT lot_allocations, lot2_carton, lot2_cbm, lot2_vol_wt, lot2_gross_wt, lot9_carton, lot9_cbm, lot9_vol_wt, lot9_gross_wt, lot11_carton, lot11_cbm, lot11_vol_wt, lot11_gross_wt, total_cartons FROM schools ${divWhere}`, divParams);
    const dynamicLotTotals = new Map(); // lotKey -> { cartons, schools, cbm, vol_wt, gross_wt }

    for (const sc of allProjectSchools) {
        const alloc = parseJsonSafe(sc.lot_allocations, {});
        for (const [rawK, rawV] of Object.entries(alloc || {})) {
            const k = normalizeLotKey(rawK);
            const qty = Number(rawV || 0);
            if (!k) continue;
            lotKeySet.add(k);
            if (!dynamicLotTotals.has(k)) dynamicLotTotals.set(k, { cartons: 0, schools: 0, cbm: 0, vol_wt: 0, gross_wt: 0 });
            if (qty > 0) {
                const bucket = dynamicLotTotals.get(k);
                bucket.cartons += qty;
                bucket.schools += 1;
            }
        }
        // Accumulate legacy CBM/Vol/GrossWt metrics if SME Lot 2/9/11 present
        if (dynamicLotTotals.has('LOT 2')) {
            const b = dynamicLotTotals.get('LOT 2');
            b.cbm += Number(sc.lot2_cbm || 0);
            b.vol_wt += Number(sc.lot2_vol_wt || 0);
            b.gross_wt += Number(sc.lot2_gross_wt || 0);
        }
        if (dynamicLotTotals.has('LOT 9')) {
            const b = dynamicLotTotals.get('LOT 9');
            b.cbm += Number(sc.lot9_cbm || 0);
            b.vol_wt += Number(sc.lot9_vol_wt || 0);
            b.gross_wt += Number(sc.lot9_gross_wt || 0);
        }
        if (dynamicLotTotals.has('LOT 11')) {
            const b = dynamicLotTotals.get('LOT 11');
            b.cbm += Number(sc.lot11_cbm || 0);
            b.vol_wt += Number(sc.lot11_vol_wt || 0);
            b.gross_wt += Number(sc.lot11_gross_wt || 0);
        }
    }

    const projectLotKeys = sortLotKeys(Array.from(lotKeySet));

    // 1. Gather regional summary stats dynamically
    const regionalStats = [];
    let grandTotal = 0;
    let grandDone = 0;
    let grandPending = 0;

    for (const reg of regionsToExport) {
        const row = await db.get(
            `SELECT
                COUNT(*) as total,
                SUM(CASE WHEN delivery_status IN ('Done', 'Delivered', 'Completed') THEN 1 ELSE 0 END) as done,
                SUM(CASE WHEN delivery_status NOT IN ('Done', 'Delivered', 'Completed') THEN 1 ELSE 0 END) as pending
             FROM schools WHERE project_id = ? AND region = ?`,
            [pid, reg]
        );
        const total = Number(row?.total || 0);
        const done = Number(row?.done || 0);
        const pending = Number(row?.pending || 0);
        const pct = total > 0 ? Math.round((done / total) * 10000) / 100 : 0;
        regionalStats.push({ region: reg, total, done, pending, pct });
        grandTotal += total;
        grandDone += done;
        grandPending += pending;
    }

    // Sheet: Summary
    const summaryRows = [
        ['', `Delivery Status Overview — ${projectLabel}`, '', '', '', '', 'Contract:', project?.contract_no || '', 'Generated:', new Date().toISOString().slice(0, 19).replace('T', ' ')],
        [],
        ['Region', 'Total Deliveries', 'Total Completed (Done)', 'Total Pending', '% Completed']
    ];
    for (const st of regionalStats) {
        summaryRows.push([st.region, st.total, st.done, st.pending, `${st.pct}%`]);
    }
    summaryRows.push([]);
    summaryRows.push([
        'OVERALL STATUS',
        grandTotal,
        grandDone,
        grandPending,
        `${grandTotal > 0 ? (Math.round((grandDone / grandTotal) * 10000) / 100) : 0}%`
    ]);
    const wsSummary = XLSX.utils.aoa_to_sheet(summaryRows);
    wsSummary['!cols'] = [{ wch: 22 }, { wch: 18 }, { wch: 22 }, { wch: 16 }, { wch: 16 }];
    XLSX.utils.book_append_sheet(wb, wsSummary, 'Summary');

    // Sheet: Summary (Details) - Division Breakdown
    const divRowsDb = await db.query(
        `SELECT region, division,
            SUM(CASE WHEN delivery_status IN ('Done', 'Delivered', 'Completed') THEN 1 ELSE 0 END) as done,
            SUM(CASE WHEN delivery_status NOT IN ('Done', 'Delivered', 'Completed') THEN 1 ELSE 0 END) as pending,
            COUNT(*) as total,
            SUM(total_cartons) as cartons
         FROM schools ${divWhere}
         GROUP BY region, division
         ORDER BY region, division`,
        divParams
    );
    const detailRows = [['Region', 'Division', 'Done', 'Pending', 'Total Deliveries', '% Completion', 'Total Cartons']];
    for (const d of divRowsDb) {
        const total = Number(d.total || 0);
        const done = Number(d.done || 0);
        const pct = total > 0 ? Math.round((done / total) * 10000) / 100 : 0;
        detailRows.push([d.region, d.division, done, Number(d.pending || 0), total, `${pct}%`, Number(d.cartons || 0)]);
    }
    const wsDetails = XLSX.utils.aoa_to_sheet(detailRows);
    wsDetails['!cols'] = [{ wch: 16 }, { wch: 28 }, { wch: 10 }, { wch: 10 }, { wch: 16 }, { wch: 14 }, { wch: 14 }];
    XLSX.utils.book_append_sheet(wb, wsDetails, 'Summary (Details)');

    // Dynamic Regional Sheets with EXACT Project Lot Columns
    const usedNames = new Set(['Summary', 'Summary (Details)', 'Items Summary']);
    for (const reg of regionsToExport) {
        const schools = await db.query(
            `SELECT * FROM schools WHERE project_id = ? AND region = ? ORDER BY division, municipality, school_id`,
            [pid, reg]
        );

        const header = [
            'No.',
            'SCHOOL ID',
            'SCHOOL NAME',
            'Municipality',
            'Division',
            'RECEIVED BY',
            'DATE RECEIVED',
            'POSITION',
            'CONTACT NO.',
            ...projectLotKeys,
            'TOTAL CARTONS',
            'STATUS (Done/Pending)',
            'REMARKS',
            'Authorization'
        ];

        const sheetRows = [header];
        schools.forEach((s, idx) => {
            const stLabel = ['Done', 'Delivered', 'Completed'].includes(s.delivery_status) ? 'Done' : (s.delivery_status || 'Pending');
            const alloc = parseJsonSafe(s.lot_allocations, {});
            const lotCells = projectLotKeys.map(lk => {
                const v = alloc[lk];
                if (v !== undefined && v !== null && v !== '') return v;
                // Preserve SME regional auth values if no numeric allocation present
                if (lk === 'LOT 2' && s.lot2_auth) return s.lot2_auth;
                if (lk === 'LOT 7' && s.lot7_auth) return s.lot7_auth;
                if (lk === 'LOT 9' && s.lot9_auth) return s.lot9_auth;
                if (lk === 'LOT 11' && s.lot11_auth) return s.lot11_auth;
                return 0;
            });

            sheetRows.push([
                idx + 1,
                s.school_id,
                s.school_name,
                s.municipality,
                s.division,
                s.received_by || '',
                s.date_received || '',
                s.received_position || '',
                s.received_contact || s.contact_number || '',
                ...lotCells,
                Number(s.total_cartons || 0),
                stLabel,
                s.remarks || (stLabel === 'Done' ? 'Delivered' : 'Not yet delivered'),
                s.authorization || ''
            ]);
        });

        const wsReg = XLSX.utils.aoa_to_sheet(sheetRows);
        wsReg['!cols'] = [
            { wch: 6 }, { wch: 12 }, { wch: 40 }, { wch: 22 }, { wch: 22 },
            { wch: 26 }, { wch: 14 }, { wch: 22 }, { wch: 16 },
            ...projectLotKeys.map(() => ({ wch: 12 })),
            { wch: 14 }, { wch: 18 }, { wch: 28 }, { wch: 32 }
        ];
        let tabName = sanitizeSheetName(reg);
        let suffix = 2;
        while (usedNames.has(tabName)) {
            tabName = `${sanitizeSheetName(reg).slice(0, 28)} ${suffix++}`;
        }
        usedNames.add(tabName);
        XLSX.utils.book_append_sheet(wb, wsReg, tabName);
    }

    // Sheet: Dynamic Items Summary (Exact lots belonging to this project)
    const itemsSummaryRows = [
        ['Lot / Package', 'Description', 'Assigned Schools', 'Sum of Total Carton', 'Total Cubic Meter (CBM)', 'Sum of Vol Wt (kg)', 'Total Gross Weight (kg)']
    ];
    let grandCartons = 0;
    for (const lk of projectLotKeys) {
        const b = dynamicLotTotals.get(lk) || { cartons: 0, schools: 0, cbm: 0, vol_wt: 0, gross_wt: 0 };
        grandCartons += b.cartons;
        itemsSummaryRows.push([
            lk,
            lotDescMap.get(lk) || `${project?.cargo_type || 'Contract'} Cargo`,
            b.schools,
            Math.round(b.cartons),
            Number(b.cbm.toFixed(2)),
            Number(b.vol_wt.toFixed(2)),
            Number(b.gross_wt.toFixed(2))
        ]);
    }
    const allCtnsSum = allProjectSchools.reduce((s, r) => s + Number(r.total_cartons || 0), 0);
    itemsSummaryRows.push([
        'TOTAL PROJECT CARGO',
        project?.cargo_type || 'Combined Project Cartons',
        allProjectSchools.length,
        Math.round(allCtnsSum || grandCartons),
        '',
        '',
        ''
    ]);
    const wsItems = XLSX.utils.aoa_to_sheet(itemsSummaryRows);
    wsItems['!cols'] = [{ wch: 20 }, { wch: 30 }, { wch: 16 }, { wch: 20 }, { wch: 22 }, { wch: 20 }, { wch: 22 }];
    XLSX.utils.book_append_sheet(wb, wsItems, 'Items Summary');

    return XLSX.write(wb, { type: 'buffer', bookType: 'xlsx' });
}

/**
 * Syncs the extracted updatedSME.pdf regional delivery status snapshot
 * (database/updated_sme_sync.json) into the SME 2 project workspace.
 */
export async function syncUpdatedSmeJson(smeProjectId = 1) {
    const pid = Number(smeProjectId || 1);
    const jsonPath = path.join(ROOT_DIR, 'database', 'updated_sme_sync.json');
    if (!fs.existsSync(jsonPath)) return { synced: 0, inserted: 0 };

    const payload = JSON.parse(fs.readFileSync(jsonPath, 'utf8'));
    const records = Object.values(payload.records || {});
    if (records.length === 0) return { synced: 0, inserted: 0 };

    let synced = 0;
    let inserted = 0;

    if (db.dialect === 'sqlite') {
        const sqlite = db.sqlite;
        sqlite.exec('BEGIN TRANSACTION');
        try {
            const updateStmt = sqlite.prepare(`
                UPDATE schools SET
                    region = CASE WHEN ? != '' THEN ? ELSE region END,
                    delivery_status = ?,
                    received_by = CASE WHEN ? != '' THEN ? ELSE received_by END,
                    date_received = CASE WHEN ? != '' THEN ? ELSE date_received END,
                    received_position = CASE WHEN ? != '' THEN ? ELSE received_position END,
                    received_contact = CASE WHEN ? != '' THEN ? ELSE received_contact END,
                    lot2_auth = CASE WHEN ? != '' THEN ? ELSE lot2_auth END,
                    lot7_auth = CASE WHEN ? != '' THEN ? ELSE lot7_auth END,
                    lot9_auth = CASE WHEN ? != '' THEN ? ELSE lot9_auth END,
                    lot11_auth = CASE WHEN ? != '' THEN ? ELSE lot11_auth END,
                    remarks = ?,
                    "authorization" = ?,
                    in_target_region = 1
                WHERE project_id = ? AND school_id = ?
            `);
            const insertStmt = sqlite.prepare(`
                INSERT OR IGNORE INTO schools (
                    project_id, school_id, school_name, region, division, municipality, barangay, complete_address,
                    latitude, longitude, altitude_m, contract_no, lot_no, lot_allocations, assigned_lots_label, total_cartons, warehouse,
                    delivery_status, received_by, date_received, received_position, received_contact,
                    lot2_auth, lot7_auth, lot9_auth, lot11_auth, remarks, "authorization", in_target_region
                ) VALUES (?, ?, ?, ?, ?, ?, 'Poblacion', ?, ?, ?, ?, '2025-BLR4(001)-BVI-CB002-C171, C173 & C174', 'LOT NO. 2, 9 & 11', '{"LOT 2":7,"LOT 9":11,"LOT 11":9}', 'LOT NO. 2, 9 & 11', 27, 'Cebu Hub',
                          ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
            `);

            for (const rec of records) {
                const reg = normalizeRegionName(rec.region);
                const r = updateStmt.run(
                    reg, reg,
                    rec.delivery_status || 'Pending',
                    rec.received_by || '', rec.received_by || '',
                    rec.date_received || '', rec.date_received || '',
                    rec.received_position || '', rec.received_position || '',
                    rec.received_contact || '', rec.received_contact || '',
                    rec.lot2_auth || '', rec.lot2_auth || '',
                    rec.lot7_auth || '', rec.lot7_auth || '',
                    rec.lot9_auth || '', rec.lot9_auth || '',
                    rec.lot11_auth || '', rec.lot11_auth || '',
                    rec.remarks || (rec.delivery_status === 'Done' ? 'Delivered' : 'Not yet delivered'),
                    rec.authorization || '',
                    pid,
                    String(rec.school_id)
                );
                if (r.changes > 0) {
                    synced++;
                } else {
                    const [lat, lng, alt] = computeCoords(rec.school_id, reg, rec.municipality || '');
                    const addr = `${rec.municipality || ''}, ${rec.division || ''}, ${reg}`;
                    const ins = insertStmt.run(
                        pid,
                        String(rec.school_id),
                        rec.school_name || `DepEd School ${rec.school_id}`,
                        reg,
                        rec.division || 'Unknown Division',
                        rec.municipality || 'Unknown Municipality',
                        addr,
                        lat, lng, alt,
                        rec.delivery_status || 'Pending',
                        rec.received_by || '',
                        rec.date_received || '',
                        rec.received_position || '',
                        rec.received_contact || '',
                        rec.lot2_auth || '',
                        rec.lot7_auth || '',
                        rec.lot9_auth || '',
                        rec.lot11_auth || '',
                        rec.remarks || (rec.delivery_status === 'Done' ? 'Delivered' : 'Not yet delivered'),
                        rec.authorization || ''
                    );
                    if (ins.changes > 0) inserted++;
                }
            }
            sqlite.exec('COMMIT');
        } catch (err) {
            sqlite.exec('ROLLBACK');
            throw err;
        }
    } else if (db.dialect === 'postgres') {
        const deduped = Array.from(
            new Map(records.map(r => [String(r.school_id), r])).values()
        );
        const client = await db.pgPool.connect();
        try {
            await client.query('BEGIN');
            const cols = [
                'project_id', 'school_id', 'school_name', 'region', 'division', 'municipality', 'barangay', 'complete_address',
                'latitude', 'longitude', 'altitude_m', 'contract_no', 'lot_no', 'lot_allocations', 'assigned_lots_label', 'total_cartons', 'warehouse',
                'delivery_status', 'received_by', 'date_received', 'received_position', 'received_contact',
                'lot2_auth', 'lot7_auth', 'lot9_auth', 'lot11_auth', 'remarks', '"authorization"', 'in_target_region'
            ];
            const BATCH_SIZE = 200;
            for (let i = 0; i < deduped.length; i += BATCH_SIZE) {
                const batch = deduped.slice(i, i + BATCH_SIZE);
                const values = [];
                const tuples = [];
                let pIdx = 1;
                for (const rec of batch) {
                    const reg = normalizeRegionName(rec.region);
                    const [lat, lng, alt] = computeCoords(rec.school_id, reg, rec.municipality || '');
                    const addr = `${rec.municipality || ''}, ${rec.division || ''}, ${reg}`;
                    const rowVals = [
                        pid,
                        String(rec.school_id),
                        rec.school_name || `DepEd School ${rec.school_id}`,
                        reg,
                        rec.division || 'Unknown Division',
                        rec.municipality || 'Unknown Municipality',
                        'Poblacion',
                        addr,
                        lat, lng, alt,
                        '2025-BLR4(001)-BVI-CB002-C171, C173 & C174',
                        'LOT NO. 2, 9 & 11',
                        '{"LOT 2":7,"LOT 9":11,"LOT 11":9}',
                        'LOT NO. 2, 9 & 11',
                        27,
                        'Cebu Hub',
                        rec.delivery_status || 'Pending',
                        rec.received_by || '',
                        rec.date_received || '',
                        rec.received_position || '',
                        rec.received_contact || '',
                        rec.lot2_auth || '',
                        rec.lot7_auth || '',
                        rec.lot9_auth || '',
                        rec.lot11_auth || '',
                        rec.remarks || (rec.delivery_status === 'Done' ? 'Delivered' : 'Not yet delivered'),
                        rec.authorization || '',
                        1
                    ];
                    const placeholders = rowVals.map(() => `$${pIdx++}`);
                    tuples.push(`(${placeholders.join(', ')})`);
                    values.push(...rowVals);
                }
                await client.query(
                    `INSERT INTO schools (${cols.join(', ')})
                     VALUES ${tuples.join(', ')}
                     ON CONFLICT (project_id, school_id) DO UPDATE SET
                        region = CASE WHEN EXCLUDED.region != '' THEN EXCLUDED.region ELSE schools.region END,
                        delivery_status = EXCLUDED.delivery_status,
                        received_by = COALESCE(NULLIF(EXCLUDED.received_by, ''), schools.received_by),
                        date_received = COALESCE(NULLIF(EXCLUDED.date_received, ''), schools.date_received),
                        received_position = COALESCE(NULLIF(EXCLUDED.received_position, ''), schools.received_position),
                        received_contact = COALESCE(NULLIF(EXCLUDED.received_contact, ''), schools.received_contact),
                        lot2_auth = COALESCE(NULLIF(EXCLUDED.lot2_auth, ''), schools.lot2_auth),
                        lot7_auth = COALESCE(NULLIF(EXCLUDED.lot7_auth, ''), schools.lot7_auth),
                        lot9_auth = COALESCE(NULLIF(EXCLUDED.lot9_auth, ''), schools.lot9_auth),
                        lot11_auth = COALESCE(NULLIF(EXCLUDED.lot11_auth, ''), schools.lot11_auth),
                        remarks = EXCLUDED.remarks,
                        "authorization" = EXCLUDED."authorization",
                        in_target_region = 1`,
                    values
                );
                synced += batch.length;
            }
            await client.query('COMMIT');
        } catch (err) {
            await client.query('ROLLBACK');
            throw err;
        } finally {
            client.release();
        }
    } else {
        for (const rec of records) {
            const reg = normalizeRegionName(rec.region);
            const r = await db.run(
                `UPDATE schools SET
                    delivery_status = ?, received_by = COALESCE(NULLIF(?, ''), received_by),
                    date_received = COALESCE(NULLIF(?, ''), date_received),
                    received_position = COALESCE(NULLIF(?, ''), received_position),
                    received_contact = COALESCE(NULLIF(?, ''), received_contact),
                    lot2_auth = COALESCE(NULLIF(?, ''), lot2_auth),
                    lot7_auth = COALESCE(NULLIF(?, ''), lot7_auth),
                    lot9_auth = COALESCE(NULLIF(?, ''), lot9_auth),
                    lot11_auth = COALESCE(NULLIF(?, ''), lot11_auth),
                    remarks = ?, authorization = ?, in_target_region = 1
                 WHERE project_id = ? AND school_id = ?`,
                [
                    rec.delivery_status || 'Pending',
                    rec.received_by || '', rec.date_received || '', rec.received_position || '', rec.received_contact || '',
                    rec.lot2_auth || '', rec.lot7_auth || '', rec.lot9_auth || '', rec.lot11_auth || '',
                    rec.remarks || '', rec.authorization || '', pid, String(rec.school_id)
                ]
            );
            if (r.changes > 0) synced++;
        }
    }

    await db.syncProjectRegionsJson(pid);
    console.log(`[updatedSME] Synced ${synced} existing schools & inserted ${inserted} additional regional schools into SME 2 (project #${pid}).`);
    return { synced, inserted };
}
