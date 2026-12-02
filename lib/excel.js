/**
 * GKE Logistics Hub - DepEd Excel (.xlsx) Importer & Exporter
 * Parses all 9,734 schools from Raw Data, Item Parameters / Raw Item list,
 * and regional status/authorization sheets (Region VI, VII, VIII, XI, XII, CARAGA Region).
 * Exports Mam Steph's exact multi-sheet workbook format.
 */

import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';
import _XLSX from 'xlsx';
import { db, TARGET_REGIONS, normalizeRegionName, formatAssignedLots } from './db.js';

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
    'NCR': [14.599, 120.984]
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

export async function importWorkbookBuffer(bufferOrPath) {
    const t0 = Date.now();
    const rawBuf = typeof bufferOrPath === 'string' ? fs.readFileSync(bufferOrPath) : bufferOrPath;
    const wb = XLSX.read(rawBuf, { type: 'buffer', cellDates: false });

    const sheetNames = wb.SheetNames || [];
    console.log(`[Excel] Parsing workbook with sheets: ${sheetNames.join(', ')}`);

    // 1. Parse Regional Status & Authorization Sheets first
    const regionalStatusMap = new Map(); // school_id -> status object
    const regionSheets = ['Region VI', 'Region VII', 'Region VIII', 'Region XI', 'Region XII', 'CARAGA Region'];

    for (const rSheet of regionSheets) {
        const ws = wb.Sheets[rSheet];
        if (!ws) continue;
        const rows = XLSX.utils.sheet_to_json(ws, { header: 1, defval: '' });
        if (rows.length < 2) continue;

        const header = rows[0].map(h => str(h).toUpperCase());
        // Detect if K is LOT 9 or LOT 7, L is LOT 11 or LOT 9
        const colKIsLot9 = (header[10] || '').includes('9');
        const colLIsLot11 = (header[11] || '').includes('11');

        for (let i = 1; i < rows.length; i++) {
            const r = rows[i];
            const sid = str(r[1]);
            if (!sid) continue;

            const rawStatus = str(r[12]) || 'Pending';
            const normalizedStatus = /^done$/i.test(rawStatus)
                ? 'Done'
                : (/transit/i.test(rawStatus) ? 'In-Transit' : 'Pending');

            regionalStatusMap.set(sid, {
                sheet_region: rSheet,
                received_by: str(r[5]),
                date_received: excelSerialToDateString(r[6]),
                received_position: str(r[7]),
                received_contact: str(r[8]),
                lot2_auth: str(r[9]),
                lot7_auth: colKIsLot9 ? '' : str(r[10]),
                lot9_auth: colKIsLot9 ? str(r[10]) : str(r[11]),
                lot11_auth: colLIsLot11 ? str(r[11]) : '',
                delivery_status: normalizedStatus,
                remarks: str(r[13]) === '`' ? '' : str(r[13]),
                authorization: str(r[14]) === '`' ? '' : str(r[14])
            });
        }
    }

    // 2. Parse Raw Data (All 9,734 Schools)
    const rawWs = wb.Sheets['Raw Data'];
    const parsedSchools = [];
    if (rawWs) {
        const rows = XLSX.utils.sheet_to_json(rawWs, { header: 1, defval: '' });
        for (let i = 1; i < rows.length; i++) {
            const r = rows[i];
            const sid = str(r[1]);
            const sname = str(r[2]);
            if (!sid || !sname) continue;

            const rawRegion = str(r[27]);
            const regStatus = regionalStatusMap.get(sid);
            const region = normalizeRegionName(rawRegion || regStatus?.sheet_region || 'Unassigned');
            const division = str(r[26]) || 'Unknown Division';
            const municipality = str(r[25]) || 'Unknown Municipality';
            const address = str(r[3]) || `${municipality}, ${division}, ${region}`;

            const l2Carton = Math.round(num(r[9]));
            const l2Cbm = num(r[10]);
            const l2VolWt = num(r[11]);
            const l2GrossWt = num(r[12]);

            const l9Carton = Math.round(num(r[14]));
            const l9Cbm = num(r[15]);
            const l9VolWt = num(r[16]);
            const l9GrossWt = num(r[17]);

            const l11Carton = Math.round(num(r[19]));
            const l11Cbm = num(r[20]);
            const l11VolWt = num(r[21]);
            const l11GrossWt = num(r[22]);

            const totalCartons = Math.round(num(r[23])) || (l2Carton + l9Carton + l11Carton);
            const [lat, lng, alt] = computeCoords(sid, region, municipality);

            const schoolObj = {
                school_id: sid,
                school_name: sname,
                region,
                division,
                municipality,
                barangay: 'Poblacion',
                complete_address: address,
                latitude: lat,
                longitude: lng,
                altitude_m: alt,
                contract_no: '2025-BLR4(001)-BVI-CB002-C171, C173 & C174',
                lot2_code: str(r[8]),
                lot2_carton: l2Carton,
                lot2_cbm: l2Cbm,
                lot2_vol_wt: l2VolWt,
                lot2_gross_wt: l2GrossWt,
                lot9_code: str(r[13]),
                lot9_carton: l9Carton,
                lot9_cbm: l9Cbm,
                lot9_vol_wt: l9VolWt,
                lot9_gross_wt: l9GrossWt,
                lot11_code: str(r[18]),
                lot11_carton: l11Carton,
                lot11_cbm: l11Cbm,
                lot11_vol_wt: l11VolWt,
                lot11_gross_wt: l11GrossWt,
                total_cartons: totalCartons,
                warehouse: str(r[24]) || 'Cebu Hub',
                contact_person: str(r[4]) || 'Property Custodian',
                contact_position: str(r[5]) || 'Property Custodian',
                contact_email: str(r[6]) || `${sid}@deped.gov.ph`,
                contact_number: str(r[7]) || '',
                delivery_status: regStatus ? regStatus.delivery_status : 'Pending',
                received_by: regStatus?.received_by || '',
                date_received: regStatus?.date_received || '',
                received_position: regStatus?.received_position || '',
                received_contact: regStatus?.received_contact || '',
                lot2_auth: regStatus?.lot2_auth || '',
                lot7_auth: regStatus?.lot7_auth || '',
                lot9_auth: regStatus?.lot9_auth || '',
                lot11_auth: regStatus?.lot11_auth || '',
                remarks: regStatus?.remarks || 'Not yet delivered',
                authorization: regStatus?.authorization || '',
                in_target_region: (TARGET_REGIONS.includes(region) || Boolean(regStatus)) ? 1 : 0
            };
            schoolObj.lot_no = formatAssignedLots(schoolObj);
            parsedSchools.push(schoolObj);
        }
    }

    // 3. Parse Item Checklists from Item Parameters & Raw Item list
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
            checklistItems.push({
                source_sheet: 'Item Parameters',
                lot_no: `Lot ${lotNo.replace(/lot\s*/i, '')}`,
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
            checklistItems.push({
                source_sheet: 'Raw Item list',
                lot_no: `Lot ${lotNo.replace(/lot\s*/i, '')}`,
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

    // 4. Bulk Upsert into Database (fast SQLite transaction OR standard SQL for PG/MySQL)
    let schoolsUpserted = 0;
    let statusUpdated = 0;

    if (db.dialect === 'sqlite') {
        const sqlite = db.sqlite;
        sqlite.exec('BEGIN TRANSACTION');
        try {
            if (parsedSchools.length > 0) {
                const upsertStmt = sqlite.prepare(`
                    INSERT INTO schools (
                        school_id, school_name, region, division, municipality, barangay, complete_address,
                        latitude, longitude, altitude_m, contract_no, lot_no,
                        contact_person, contact_position, contact_number, contact_email,
                        lot2_code, lot2_carton, lot2_cbm, lot2_vol_wt, lot2_gross_wt,
                        lot9_code, lot9_carton, lot9_cbm, lot9_vol_wt, lot9_gross_wt,
                        lot11_code, lot11_carton, lot11_cbm, lot11_vol_wt, lot11_gross_wt,
                        total_cartons, warehouse, delivery_status,
                        received_by, date_received, received_position, received_contact,
                        lot2_auth, lot7_auth, lot9_auth, lot11_auth, remarks, authorization, in_target_region
                    ) VALUES (
                        ?, ?, ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?, ?, ?, ?, ?
                    )
                    ON CONFLICT(school_id) DO UPDATE SET
                        school_name = excluded.school_name,
                        region = excluded.region,
                        division = excluded.division,
                        municipality = excluded.municipality,
                        complete_address = excluded.complete_address,
                        latitude = CASE WHEN schools.pin_verified = 1 THEN schools.latitude ELSE excluded.latitude END,
                        longitude = CASE WHEN schools.pin_verified = 1 THEN schools.longitude ELSE excluded.longitude END,
                        lot_no = excluded.lot_no,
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
                        received_by = excluded.received_by,
                        date_received = excluded.date_received,
                        received_position = excluded.received_position,
                        received_contact = excluded.received_contact,
                        lot2_auth = excluded.lot2_auth,
                        lot7_auth = excluded.lot7_auth,
                        lot9_auth = excluded.lot9_auth,
                        lot11_auth = excluded.lot11_auth,
                        remarks = excluded.remarks,
                        authorization = CASE WHEN excluded.authorization != '' THEN excluded.authorization ELSE COALESCE(schools.authorization, '') END,
                        in_target_region = excluded.in_target_region
                `);

                for (const s of parsedSchools) {
                    upsertStmt.run(
                        s.school_id, s.school_name, s.region, s.division, s.municipality, s.barangay, s.complete_address,
                        s.latitude, s.longitude, s.altitude_m, s.contract_no, s.lot_no,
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
                // Status-only regional sheet upload!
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
                        authorization = ?
                    WHERE school_id = ?
                `);
                for (const [sid, st] of regionalStatusMap.entries()) {
                    const r = updateStmt.run(
                        st.delivery_status, st.received_by, st.date_received, st.received_position, st.received_contact,
                        st.lot2_auth, st.lot7_auth, st.lot9_auth, st.lot11_auth, st.remarks, st.authorization || '', sid
                    );
                    if (r.changes > 0) statusUpdated++;
                }
            }

            if (checklistItems.length > 0) {
                sqlite.exec('DELETE FROM item_checklists');
                const itemStmt = sqlite.prepare(`
                    INSERT INTO item_checklists (
                        source_sheet, lot_no, item_no, key_stage, item_name, unit,
                        qty_g1_g3, qty_g4_g6, qty_shs_core, qty_shs_stem, total_qty,
                        pcs_per_inner_box, inner_box_qty, total_carton, dimensions_cm,
                        cbm_per_carton, total_cbm, vol_wt_per_carton, total_vol_wt,
                        gross_wt_kg, total_gross_wt_kg, remarks
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                `);
                for (const it of checklistItems) {
                    itemStmt.run(
                        it.source_sheet, it.lot_no, it.item_no, it.key_stage, it.item_name, it.unit,
                        it.qty_g1_g3, it.qty_g4_g6, it.qty_shs_core, it.qty_shs_stem, it.total_qty,
                        it.pcs_per_inner_box, it.inner_box_qty, it.total_carton, it.dimensions_cm,
                        it.cbm_per_carton, it.total_cbm, it.vol_wt_per_carton, it.total_vol_wt,
                        it.gross_wt_kg, it.total_gross_wt_kg, it.remarks
                    );
                }
            }

            sqlite.exec('COMMIT');
        } catch (err) {
            sqlite.exec('ROLLBACK');
            throw err;
        }
    } else if (db.dialect === 'postgres') {
        // Fast batched PostgreSQL bulk upsert (seconds instead of 15+ mins for 9,734 schools)
        const dedupedSchools = Array.from(
            new Map(parsedSchools.map(s => [s.school_id, s])).values()
        );
        const client = await db.pgPool.connect();
        try {
            await client.query('BEGIN');
            if (dedupedSchools.length > 0) {
                const cols = [
                    'school_id', 'school_name', 'region', 'division', 'municipality', 'barangay', 'complete_address',
                    'latitude', 'longitude', 'altitude_m', 'contract_no', 'lot_no',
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
                            s.school_id, s.school_name, s.region, s.division, s.municipality, s.barangay, s.complete_address,
                            s.latitude, s.longitude, s.altitude_m, s.contract_no, s.lot_no,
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
                         ON CONFLICT (school_id) DO UPDATE SET
                            school_name = EXCLUDED.school_name,
                            region = EXCLUDED.region,
                            division = EXCLUDED.division,
                            municipality = EXCLUDED.municipality,
                            complete_address = EXCLUDED.complete_address,
                            latitude = CASE WHEN schools.pin_verified = 1 THEN schools.latitude ELSE EXCLUDED.latitude END,
                            longitude = CASE WHEN schools.pin_verified = 1 THEN schools.longitude ELSE EXCLUDED.longitude END,
                            lot_no = EXCLUDED.lot_no,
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
                            received_by = EXCLUDED.received_by,
                            date_received = EXCLUDED.date_received,
                            received_position = EXCLUDED.received_position,
                            received_contact = EXCLUDED.received_contact,
                            lot2_auth = EXCLUDED.lot2_auth,
                            lot7_auth = EXCLUDED.lot7_auth,
                            lot9_auth = EXCLUDED.lot9_auth,
                            lot11_auth = EXCLUDED.lot11_auth,
                            remarks = EXCLUDED.remarks,
                            "authorization" = CASE WHEN EXCLUDED."authorization" != '' THEN EXCLUDED."authorization" ELSE COALESCE(schools."authorization", '') END,
                            in_target_region = EXCLUDED.in_target_region`,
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
                         WHERE school_id = $12`,
                        [
                            st.delivery_status, st.received_by, st.date_received, st.received_position, st.received_contact,
                            st.lot2_auth, st.lot7_auth, st.lot9_auth, st.lot11_auth, st.remarks, st.authorization || '', sid
                        ]
                    );
                    if (r.rowCount > 0) statusUpdated++;
                }
            }

            if (checklistItems.length > 0) {
                await client.query('DELETE FROM item_checklists');
                const itemCols = [
                    'source_sheet', 'lot_no', 'item_no', 'key_stage', 'item_name', 'unit',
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
                            it.source_sheet, it.lot_no, it.item_no, it.key_stage, it.item_name, it.unit,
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
            const exists = await db.get('SELECT id, pin_verified FROM schools WHERE school_id = ?', [s.school_id]);
            if (exists) {
                await db.run(
                    `UPDATE schools SET school_name=?, region=?, division=?, municipality=?, complete_address=?,
                     lot_no=?, lot2_carton=?, lot2_cbm=?, lot2_gross_wt=?, lot9_carton=?, lot9_cbm=?, lot9_gross_wt=?,
                     lot11_carton=?, lot11_cbm=?, lot11_gross_wt=?, total_cartons=?, warehouse=?,
                     delivery_status=?, received_by=?, date_received=?, received_position=?, received_contact=?,
                     lot2_auth=?, lot7_auth=?, lot9_auth=?, lot11_auth=?, remarks=?, authorization=?, in_target_region=?
                     WHERE school_id=?`,
                    [
                        s.school_name, s.region, s.division, s.municipality, s.complete_address,
                        s.lot_no, s.lot2_carton, s.lot2_cbm, s.lot2_gross_wt, s.lot9_carton, s.lot9_cbm, s.lot9_gross_wt,
                        s.lot11_carton, s.lot11_cbm, s.lot11_gross_wt, s.total_cartons, s.warehouse,
                        s.delivery_status, s.received_by, s.date_received, s.received_position, s.received_contact,
                        s.lot2_auth, s.lot7_auth, s.lot9_auth, s.lot11_auth, s.remarks, s.authorization || '', s.in_target_region, s.school_id
                    ]
                );
            } else {
                await db.run(
                    `INSERT INTO schools (
                        school_id, school_name, region, division, municipality, barangay, complete_address,
                        latitude, longitude, altitude_m, contract_no, lot_no,
                        contact_person, contact_position, contact_number, contact_email,
                        lot2_code, lot2_carton, lot2_cbm, lot2_vol_wt, lot2_gross_wt,
                        lot9_code, lot9_carton, lot9_cbm, lot9_vol_wt, lot9_gross_wt,
                        lot11_code, lot11_carton, lot11_cbm, lot11_vol_wt, lot11_gross_wt,
                        total_cartons, warehouse, delivery_status,
                        received_by, date_received, received_position, received_contact,
                        lot2_auth, lot7_auth, lot9_auth, lot11_auth, remarks, authorization, in_target_region
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                    [
                        s.school_id, s.school_name, s.region, s.division, s.municipality, s.barangay, s.complete_address,
                        s.latitude, s.longitude, s.altitude_m, s.contract_no, s.lot_no,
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
            await db.run('DELETE FROM item_checklists');
            for (const it of checklistItems) {
                await db.run(
                    `INSERT INTO item_checklists (
                        source_sheet, lot_no, item_no, key_stage, item_name, unit,
                        qty_g1_g3, qty_g4_g6, qty_shs_core, qty_shs_stem, total_qty,
                        pcs_per_inner_box, inner_box_qty, total_carton, dimensions_cm,
                        cbm_per_carton, total_cbm, vol_wt_per_carton, total_vol_wt,
                        gross_wt_kg, total_gross_wt_kg, remarks
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                    [
                        it.source_sheet, it.lot_no, it.item_no, it.key_stage, it.item_name, it.unit,
                        it.qty_g1_g3, it.qty_g4_g6, it.qty_shs_core, it.qty_shs_stem, it.total_qty,
                        it.pcs_per_inner_box, it.inner_box_qty, it.total_carton, it.dimensions_cm,
                        it.cbm_per_carton, it.total_cbm, it.vol_wt_per_carton, it.total_vol_wt,
                        it.gross_wt_kg, it.total_gross_wt_kg, it.remarks
                    ]
                );
            }
        }
    }

    const elapsedMs = Date.now() - t0;
    console.log(`[Excel] Import complete in ${elapsedMs}ms: ${schoolsUpserted} schools, ${regionalStatusMap.size} regional statuses, ${checklistItems.length} checklist items.`);

    return {
        schoolsUpserted,
        regionalStatusesParsed: regionalStatusMap.size,
        statusUpdated,
        checklistItemsImported: checklistItems.length,
        elapsedMs
    };
}

/**
 * Generates an Excel (.xlsx) workbook buffer matching Mam Steph's exact spreadsheet format:
 * - Summary
 * - Summary (Details)
 * - Region VI, Region VII, Region VIII, Region XI, Region XII, CARAGA Region
 * - Items Summary
 * - Raw Data (if full export or filtered by region)
 */
export async function exportUpdatedWorkbookBuffer(regionFilter = null) {
    const wb = XLSX.utils.book_new();
    const regionsToExport = regionFilter && TARGET_REGIONS.includes(regionFilter)
        ? [regionFilter]
        : TARGET_REGIONS;

    // 1. Gather regional summary stats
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
             FROM schools WHERE region = ?`,
            [reg]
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

    // Sheet: Summary (Mam Steph's Overview format)
    const summaryRows = [
        ['', 'Delivery Status Overview (GKE Logistics Hub - Updated Live Export)', '', '', '', '', '', 'Generated:', new Date().toISOString().slice(0, 19).replace('T', ' ')],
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
    const divParams = [];
    let divWhere = 'WHERE in_target_region = 1';
    if (regionFilter && TARGET_REGIONS.includes(regionFilter)) {
        divWhere = 'WHERE region = ?';
        divParams.push(regionFilter);
    }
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

    // Sheets: Region VI, Region VII, Region VIII, Region XI, Region XII, CARAGA Region
    for (const reg of regionsToExport) {
        const schools = await db.query(
            `SELECT * FROM schools WHERE region = ? ORDER BY division, municipality, school_id`,
            [reg]
        );
        const usesLot9And11Headers = (reg === 'Region VI' || reg === 'Region VII' || reg === 'Region VIII' || reg === 'Region XII');
        const header = usesLot9And11Headers
            ? ['No.', 'SCHOOL ID', 'SCHOOL NAME', 'Municipality', 'Division', 'RECEIVED BY', 'DATE RECEIVED', 'POSITION', 'CONTACT NO.', 'LOT 2', 'LOT 9', 'LOT 11', 'STATUS (Done/Pending)', 'REMARKS', 'AUTHORIZATION']
            : ['No.', 'SCHOOL ID', 'SCHOOL NAME', 'Municipality', 'Division', 'RECEIVED BY', 'DATE RECEIVED', 'POSITION', 'CONTACT NO.', 'LOT 2', 'LOT 7', 'LOT 9', 'STATUS (Done/Pending)', 'REMARKS', 'AUTHORIZATION'];

        const sheetRows = [header];
        schools.forEach((s, idx) => {
            const stLabel = ['Done', 'Delivered', 'Completed'].includes(s.delivery_status) ? 'Done' : (s.delivery_status || 'Pending');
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
                s.lot2_auth || '',
                usesLot9And11Headers ? (s.lot9_auth || '') : (s.lot7_auth || ''),
                usesLot9And11Headers ? (s.lot11_auth || '') : (s.lot9_auth || ''),
                stLabel,
                s.remarks || (stLabel === 'Done' ? 'Delivered' : 'Not yet delivered'),
                s.authorization || ''
            ]);
        });

        const wsReg = XLSX.utils.aoa_to_sheet(sheetRows);
        wsReg['!cols'] = [
            { wch: 6 }, { wch: 12 }, { wch: 40 }, { wch: 22 }, { wch: 22 },
            { wch: 26 }, { wch: 14 }, { wch: 22 }, { wch: 16 },
            { wch: 10 }, { wch: 10 }, { wch: 10 }, { wch: 18 }, { wch: 28 }, { wch: 32 }
        ];
        XLSX.utils.book_append_sheet(wb, wsReg, reg);
    }

    // Sheet: Items Summary (Lot 2, Lot 9, Lot 11 Cargo Summary)
    const lotAgg = await db.get(
        `SELECT
            SUM(lot2_carton) as l2_ctns, SUM(lot2_cbm) as l2_cbm, SUM(lot2_vol_wt) as l2_vol, SUM(lot2_gross_wt) as l2_wt,
            SUM(lot9_carton) as l9_ctns, SUM(lot9_cbm) as l9_cbm, SUM(lot9_vol_wt) as l9_vol, SUM(lot9_gross_wt) as l9_wt,
            SUM(lot11_carton) as l11_ctns, SUM(lot11_cbm) as l11_cbm, SUM(lot11_vol_wt) as l11_vol, SUM(lot11_gross_wt) as l11_wt
         FROM schools ${divWhere}`,
        divParams
    );
    const itemsSummaryRows = [
        ['Lot No.', 'Description', 'Sum of Total Carton', 'Total Cubic Meter (CBM)', 'Sum of Vol Wt (kg)', 'Total Gross Weight (kg)'],
        ['Lot No. 2', 'Science & Math Equipment', Math.round(Number(lotAgg?.l2_ctns || 0)), Number(Number(lotAgg?.l2_cbm || 0).toFixed(2)), Number(Number(lotAgg?.l2_vol || 0).toFixed(2)), Number(Number(lotAgg?.l2_wt || 0).toFixed(2))],
        ['Lot No. 9', 'Math Tools', Math.round(Number(lotAgg?.l9_ctns || 0)), Number(Number(lotAgg?.l9_cbm || 0).toFixed(2)), Number(Number(lotAgg?.l9_vol || 0).toFixed(2)), Number(Number(lotAgg?.l9_wt || 0).toFixed(2))],
        ['Lot No. 11', 'Human Anatomy Models', Math.round(Number(lotAgg?.l11_ctns || 0)), Number(Number(lotAgg?.l11_cbm || 0).toFixed(2)), Number(Number(lotAgg?.l11_vol || 0).toFixed(2)), Number(Number(lotAgg?.l11_wt || 0).toFixed(2))]
    ];
    const wsItems = XLSX.utils.aoa_to_sheet(itemsSummaryRows);
    wsItems['!cols'] = [{ wch: 14 }, { wch: 28 }, { wch: 20 }, { wch: 22 }, { wch: 20 }, { wch: 22 }];
    XLSX.utils.book_append_sheet(wb, wsItems, 'Items Summary');

    return XLSX.write(wb, { type: 'buffer', bookType: 'xlsx' });
}

/**
 * Syncs the extracted updatedSME.pdf regional delivery status snapshot
 * (database/updated_sme_sync.json) into the database, updating Done/Pending,
 * Received By, Date Received, Position, Contact, Lot auths, Remarks, and Authorization.
 */
export async function syncUpdatedSmeJson() {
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
                    authorization = ?,
                    in_target_region = 1
                WHERE school_id = ?
            `);
            const insertStmt = sqlite.prepare(`
                INSERT OR IGNORE INTO schools (
                    school_id, school_name, region, division, municipality, barangay, complete_address,
                    latitude, longitude, altitude_m, contract_no, lot_no, total_cartons, warehouse,
                    delivery_status, received_by, date_received, received_position, received_contact,
                    lot2_auth, lot7_auth, lot9_auth, lot11_auth, remarks, authorization, in_target_region
                ) VALUES (?, ?, ?, ?, ?, 'Poblacion', ?, ?, ?, ?, '2025-BLR4(001)-BVI-CB002-C171, C173 & C174', 'LOT NO. 2, 9 & 11', 27, 'Cebu Hub',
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
                    String(rec.school_id)
                );
                if (r.changes > 0) {
                    synced++;
                } else {
                    const [lat, lng, alt] = computeCoords(rec.school_id, reg, rec.municipality || '');
                    const addr = `${rec.municipality || ''}, ${rec.division || ''}, ${reg}`;
                    const ins = insertStmt.run(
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
                'school_id', 'school_name', 'region', 'division', 'municipality', 'barangay', 'complete_address',
                'latitude', 'longitude', 'altitude_m', 'contract_no', 'lot_no', 'total_cartons', 'warehouse',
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
                     ON CONFLICT (school_id) DO UPDATE SET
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
                 WHERE school_id = ?`,
                [
                    rec.delivery_status || 'Pending',
                    rec.received_by || '', rec.date_received || '', rec.received_position || '', rec.received_contact || '',
                    rec.lot2_auth || '', rec.lot7_auth || '', rec.lot9_auth || '', rec.lot11_auth || '',
                    rec.remarks || '', rec.authorization || '', String(rec.school_id)
                ]
            );
            if (r.changes > 0) synced++;
        }
    }

    console.log(`[updatedSME] Synced ${synced} existing schools & inserted ${inserted} additional regional schools from updatedSME.pdf snapshot.`);
    return { synced, inserted };
}
