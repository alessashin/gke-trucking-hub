/**
 * GKE Logistics Hub - Upgraded Production-Ready Server & API Engine
 * Features:
 * 1. Role-Based Login & RBAC (/login, /admin/users) + Cloud-Ready DB (DATABASE_URL PG/MySQL + SQLite fallback)
 * 2. Multi-Region & Division Dashboard Analytics (/dashboard)
 * 3. OSRM Road-Snapped Routing & Off-Grid Pin-Drop Coordinate Editor (/routes & /driver/pwa)
 * 4. Exact 2-Page REGION 12-COLLAGE.pdf Dynamic Printable Photo Layout (/reports/pdf-collage/:id)
 * 5. Driver PWA Shift Progress, Live Synced Chat, 1-Tap Call & SMS (/driver/pwa)
 * 6. Full 9,734 DepEd Schools Excel (.xlsx) Importer & Exporter matching Mam Steph's workbook format
 */

import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';
import {
    db,
    ALLOWED_TABLES,
    PERMISSION_DEFINITIONS,
    ALL_PERMISSION_KEYS,
    getDefaultPermissionsForRole,
    resolveUserPermissions,
    sanitizePermissionsForStorage,
    hasPermission,
    hasAnyPermission,
    countGrantedPermissions,
    sortRegionNames,
    normalizeRegionName,
    parseJsonSafe,
    normalizeLotKey,
    sortLotKeys,
    formatDynamicAssignedLots,
    formatAssignedLots,
    formatUserRoleBadge,
    hashPassword,
    verifyPassword
} from './lib/db.js';
import {
    locateDefaultExcel,
    importWorkbookBuffer,
    exportUpdatedWorkbookBuffer,
    syncUpdatedSmeJson
} from './lib/excel.js';
import {
    ensureMockPodPhotos,
    buildDynamicPodPhotoDataUri,
    buildDynamicSchoolPodPhotos
} from './lib/generate-mock-photos.js';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

let cachedGkeLogo = { path: '', mtimeMs: 0, dataUri: '' };

function locateGkeLogoPath() {
    const candidates = [
        path.join(__dirname, 'public', 'images', 'cleangkelogo.png'),
        path.join(__dirname, 'public', 'cleangkelogo.png'),
        path.join(__dirname, 'cleangkelogo.png'),
        path.join(__dirname, 'public', 'images', 'gkelogo.jpg'),
        path.join(__dirname, 'public', 'gkelogo.jpg'),
        path.join(__dirname, 'gkelogo.jpg')
    ];
    for (const p of candidates) {
        if (fs.existsSync(p) && fs.statSync(p).isFile()) return p;
    }
    return null;
}

function getGkeLogoDataUri() {
    const filePath = locateGkeLogoPath();
    if (!filePath) return '';
    try {
        const stat = fs.statSync(filePath);
        if (cachedGkeLogo.path === filePath && cachedGkeLogo.mtimeMs === stat.mtimeMs && cachedGkeLogo.dataUri) {
            return cachedGkeLogo.dataUri;
        }
        const buf = fs.readFileSync(filePath);
        const ext = path.extname(filePath).toLowerCase();
        const mime = ext === '.png' ? 'image/png' : (ext === '.webp' ? 'image/webp' : 'image/jpeg');
        const dataUri = `data:${mime};base64,${buf.toString('base64')}`;
        cachedGkeLogo = { path: filePath, mtimeMs: stat.mtimeMs, dataUri };
        return dataUri;
    } catch (_) {
        return '';
    }
}

const PORT = Number(process.env.PORT || 8000);
const HOST = process.env.HOST || '0.0.0.0';
const MAX_POD_PHOTO_BYTES = 5 * 1024 * 1024; // 5 MB safety cap per compressed POD photo

// Real-Time Operations Chat SSE Subscribers
const chatSseClients = new Set();

// Open-Meteo School Weather Forecast In-Memory Cache (30-minute TTL per rounded coordinate)
const WEATHER_CACHE_TTL_MS = 30 * 60 * 1000;
const WEATHER_CACHE_MAX_ENTRIES = 1000;
const weatherCache = new Map();

const FIELD_DELAY_CATEGORIES = [
    'Typhoon / Heavy Rain',
    'Flooded / Impassable Road',
    'Truck Mechanical Issue',
    'School / Signatory Delay',
    'No Signal / Other'
];

function normalizeDelayCategory(raw) {
    const s = String(raw || '').trim();
    if (!s) return '';
    const exact = FIELD_DELAY_CATEGORIES.find(c => c.toLowerCase() === s.toLowerCase());
    if (exact) return exact;
    const low = s.toLowerCase();
    if (low.includes('typhoon') || low.includes('rain') || low.includes('storm') || low.includes('weather')) return 'Typhoon / Heavy Rain';
    if (low.includes('flood') || low.includes('road') || low.includes('impassable') || low.includes('landslide') || low.includes('bridge')) return 'Flooded / Impassable Road';
    if (low.includes('truck') || low.includes('mechanic') || low.includes('breakdown') || low.includes('tire') || low.includes('engine')) return 'Truck Mechanical Issue';
    if (low.includes('school') || low.includes('signator') || low.includes('custodian') || low.includes('closed')) return 'School / Signatory Delay';
    if (low.includes('signal') || low.includes('other')) return 'No Signal / Other';
    return '';
}

function getDelayCategoryIcon(category) {
    if (category === 'Typhoon / Heavy Rain') return '⛈️';
    if (category === 'Flooded / Impassable Road') return '🌊';
    if (category === 'Truck Mechanical Issue') return '🔧';
    if (category === 'School / Signatory Delay') return '🏫';
    return '⚠️';
}

function formatDateOnly(val) {
    if (val === undefined || val === null || val === '') return null;
    if (val instanceof Date) {
        if (Number.isNaN(val.getTime())) return null;
        const y = val.getFullYear();
        const m = String(val.getMonth() + 1).padStart(2, '0');
        const d = String(val.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    }
    const s = String(val).trim();
    if (!s) return null;
    const m = s.match(/^(\d{4}-\d{2}-\d{2})/);
    if (m) return m[1];
    const parsed = new Date(s);
    if (Number.isNaN(parsed.getTime())) return null;
    const y = parsed.getFullYear();
    const mo = String(parsed.getMonth() + 1).padStart(2, '0');
    const da = String(parsed.getDate()).padStart(2, '0');
    return `${y}-${mo}-${da}`;
}

function formatTimestampIso(val) {
    if (val === undefined || val === null || val === '') return null;
    if (val instanceof Date) {
        const y = val.getUTCFullYear();
        return Number.isNaN(val.getTime()) || y < 2000 || y > 2100 ? null : val.toISOString();
    }
    const s = String(val).trim();
    if (!s) return null;
    // Handle Excel serial date numbers (e.g. "46322" -> 2026-10-27)
    if (/^\d{5}(\.\d+)?$/.test(s)) {
        const serial = Number(s);
        if (serial >= 36526 && serial <= 73050) {
            const ms = Math.round((serial - 25569) * 86400 * 1000);
            const d = new Date(ms);
            if (!Number.isNaN(d.getTime())) return d.toISOString().slice(0, 10) + 'T00:00:00.000Z';
        }
        return null;
    }
    // Handle 'YYYY-MM-DD HH:MM' or 'YYYY-MM-DD HH:MM:SS'
    if (/^\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}(:\d{2})?$/.test(s)) {
        const normalized = s.replace(' ', 'T') + (s.length === 16 ? ':00Z' : 'Z');
        const d = new Date(normalized);
        return Number.isNaN(d.getTime()) ? null : d.toISOString();
    }
    if (/^\d{4}-\d{2}-\d{2}$/.test(s)) {
        return `${s}T00:00:00.000Z`;
    }
    // Handle loose Excel dates like '10 - 22 - 26' or '10/22/2026'
    const looseMdy = s.match(/^(\d{1,2})\s*[-/]\s*(\d{1,2})\s*[-/]\s*(\d{2,4})$/);
    if (looseMdy) {
        const mo = Number(looseMdy[1]);
        const da = Number(looseMdy[2]);
        let yr = Number(looseMdy[3]);
        if (yr < 100) yr += 2000;
        if (mo >= 1 && mo <= 12 && da >= 1 && da <= 31 && yr >= 2000 && yr <= 2100) {
            return `${yr}-${String(mo).padStart(2, '0')}-${String(da).padStart(2, '0')}T00:00:00.000Z`;
        }
    }
    const d = new Date(s);
    if (Number.isNaN(d.getTime())) return null;
    const y = d.getUTCFullYear();
    return y >= 2000 && y <= 2100 ? d.toISOString() : null;
}

function normalizePaperTurnoverStatus(raw, fallback = 'Pending Hardcopy') {
    const s = String(raw || '').trim().toLowerCase();
    if (!s) return fallback;
    if (s.includes('received') || s === 'done' || s === 'turned over' || s === 'complete') {
        return 'Received by Coordinator';
    }
    return 'Pending Hardcopy';
}

const RESOLUTION_STATUSES = ['Open', 'Backup Requested', 'Resolved'];

function normalizeResolutionStatus(raw, fallback = 'Open') {
    const s = String(raw || '').trim().toLowerCase();
    if (!s) return fallback;
    if (s === 'resolved' || s === 'issue resolved' || s === 'closed') return 'Resolved';
    if (s === 'backup requested' || s === 'backup_requested' || s === 'backup') return 'Backup Requested';
    if (s === 'open' || s === 'active') return 'Open';
    return fallback;
}

function isCompletedDeliveryStatus(raw) {
    const s = String(raw || '').trim().toLowerCase();
    return s === 'done' || s === 'delivered' || s === 'completed';
}

function computeDriverWorkloadBadge(pendingStops, driverStatus, isAssignedBackup = false) {
    const st = String(driverStatus || '').trim().toLowerCase();
    if (isAssignedBackup || /(backup|rest|off[- ]?duty|leave|inactive|standby)/i.test(st)) {
        return 'On Backup / Rest';
    }
    const pending = Math.max(0, Number(pendingStops || 0));
    if (pending === 0) return 'Available';
    if (pending <= 3) return 'Active';
    return 'Heavy Load';
}

async function getDriverWorkloadSummary(activeProjectId, regionFilter = null) {
    const pid = Number(activeProjectId || 1);
    const todayUtc = new Date().toISOString().slice(0, 10);
    let todayManila = todayUtc;
    try {
        todayManila = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });
    } catch (_) {}

    const [driverRows, vehicleRows, deliveryRows, routeStopRows, shipmentRows, activeDelayRows] = await Promise.all([
        db.query(
            `SELECT id, name, email, assigned_region, phone, assigned_vehicle_id, truck_plate, status, home_base
             FROM users
             WHERE role = 'Field Driver'
             ORDER BY id ASC`
        ),
        db.query(
            `SELECT id, truck_code, plate_number, status, assigned_driver_id
             FROM vehicles`
        ),
        db.query(
            `SELECT d.id, d.driver_id, sh.driver_id as ship_driver_id, d.school_id,
                    d.delivery_status as del_status, d.delivered_at,
                    s.delivery_status as school_status, s.date_received, s.region as school_region
             FROM deliveries d
             LEFT JOIN shipments sh ON sh.id = d.shipment_id
             LEFT JOIN schools s ON s.id = d.school_id
             WHERE COALESCE(s.project_id, sh.project_id, d.project_id, 1) = ?`,
            [pid]
        ),
        db.query(
            `SELECT r.driver_id, rs.school_id, rs.status as stop_status,
                    s.delivery_status as school_status, s.date_received, s.region as school_region
             FROM route_stops rs
             JOIN routes r ON r.id = rs.route_id
             JOIN schools s ON s.id = rs.school_id
             WHERE s.project_id = ?`,
            [pid]
        ),
        db.query(
            `SELECT id, driver_id, region, status
             FROM shipments
             WHERE project_id = ? AND driver_id IS NOT NULL`,
            [pid]
        ),
        db.query(
            `SELECT id, driver_id, backup_driver_id, status, resolution_status
             FROM field_delays
             WHERE project_id = ? AND COALESCE(status, 'Active') != 'Resolved'`,
            [pid]
        )
    ]);

    const vehById = new Map(vehicleRows.map(v => [Number(v.id), v]));
    const vehByDriver = new Map();
    for (const v of vehicleRows) {
        if (v.assigned_driver_id) vehByDriver.set(Number(v.assigned_driver_id), v);
    }

    // Track unique stops per driver (school_id -> { completed, completedToday, region })
    const driverStopMap = new Map();
    const recordStop = (driverId, schoolId, statuses, dateValues, region) => {
        const did = Number(driverId || 0);
        const sid = Number(schoolId || 0);
        if (!did || !sid) return;
        if (!driverStopMap.has(did)) driverStopMap.set(did, new Map());
        const sMap = driverStopMap.get(did);
        const completed = statuses.some(isCompletedDeliveryStatus);
        const completedToday = completed && dateValues.some(dv => {
            const dStr = formatDateOnly(dv);
            return Boolean(dStr && (dStr === todayManila || dStr === todayUtc));
        });
        const prev = sMap.get(sid);
        if (!prev) {
            sMap.set(sid, { completed, completedToday, region: region || '' });
        } else {
            prev.completed = prev.completed || completed;
            prev.completedToday = prev.completedToday || completedToday;
            if (!prev.region && region) prev.region = region;
        }
    };

    for (const row of deliveryRows) {
        const did = Number(row.driver_id || row.ship_driver_id || 0);
        recordStop(did, row.school_id, [row.del_status, row.school_status], [row.delivered_at, row.date_received], row.school_region);
    }
    for (const row of routeStopRows) {
        recordStop(row.driver_id, row.school_id, [row.stop_status, row.school_status], [row.date_received], row.school_region);
    }

    const activeShipMap = new Map();
    const driverRegionsMap = new Map();
    for (const sh of shipmentRows) {
        const did = Number(sh.driver_id || 0);
        if (!did) continue;
        if (!isCompletedDeliveryStatus(sh.status)) {
            activeShipMap.set(did, (activeShipMap.get(did) || 0) + 1);
        }
        if (sh.region) {
            if (!driverRegionsMap.has(did)) driverRegionsMap.set(did, new Set());
            driverRegionsMap.get(did).add(String(sh.region).trim());
        }
    }

    const openDelayDriverMap = new Map();
    const backupDriverSet = new Set();
    for (const dl of activeDelayRows) {
        if (dl.driver_id) {
            const did = Number(dl.driver_id);
            openDelayDriverMap.set(did, (openDelayDriverMap.get(did) || 0) + 1);
        }
        if (dl.backup_driver_id) {
            backupDriverSet.add(Number(dl.backup_driver_id));
        }
    }

    const normRegionFilter = regionFilter && regionFilter !== 'All Regions' && regionFilter !== 'NATIONWIDE'
        ? String(regionFilter).trim().toLowerCase()
        : '';

    const summaryList = [];
    for (const d of driverRows) {
        const did = Number(d.id);
        const veh = (d.assigned_vehicle_id ? vehById.get(Number(d.assigned_vehicle_id)) : null) || vehByDriver.get(did) || null;
        const assignedTruckPlate = veh
            ? `${veh.plate_number} (${veh.truck_code})`
            : (String(d.truck_plate || '').trim() || 'Unassigned');

        const sMap = driverStopMap.get(did) || new Map();
        let completedTotal = 0;
        let completedToday = 0;
        let pendingStops = 0;
        const stopRegions = new Set();
        for (const info of sMap.values()) {
            if (info.region) stopRegions.add(String(info.region).trim().toLowerCase());
            if (info.completed) {
                completedTotal += 1;
                if (info.completedToday) completedToday += 1;
            } else {
                pendingStops += 1;
            }
        }

        const shipRegs = driverRegionsMap.get(did) || new Set();
        if (normRegionFilter) {
            const drvReg = String(d.assigned_region || '').trim().toLowerCase();
            const matchesRegion = drvReg === normRegionFilter
                || drvReg === 'all regions'
                || stopRegions.has(normRegionFilter)
                || Array.from(shipRegs).some(r => r.toLowerCase() === normRegionFilter);
            if (!matchesRegion) continue;
        }

        const isAssignedBackup = backupDriverSet.has(did);
        const workloadBadge = computeDriverWorkloadBadge(pendingStops, d.status, isAssignedBackup);

        summaryList.push({
            id: did,
            name: d.name,
            email: d.email,
            phone: d.phone || '',
            assigned_region: d.assigned_region || 'All Regions',
            home_base: d.home_base || '',
            status: d.status || 'Active',
            assigned_vehicle_id: veh ? Number(veh.id) : (d.assigned_vehicle_id ? Number(d.assigned_vehicle_id) : null),
            truck_plate: assignedTruckPlate,
            completed_total: completedTotal,
            completed_today: completedToday,
            pending_stops: pendingStops,
            total_stops: completedTotal + pendingStops,
            active_shipments: activeShipMap.get(did) || 0,
            active_delays: openDelayDriverMap.get(did) || 0,
            is_assigned_backup: isAssignedBackup,
            workload_badge: workloadBadge
        });
    }

    const badgeOrder = { 'Heavy Load': 0, 'Active': 1, 'Available': 2, 'On Backup / Rest': 3 };
    summaryList.sort((a, b) => {
        const bo = (badgeOrder[a.workload_badge] ?? 9) - (badgeOrder[b.workload_badge] ?? 9);
        if (bo !== 0) return bo;
        if (b.pending_stops !== a.pending_stops) return b.pending_stops - a.pending_stops;
        return String(a.name || '').localeCompare(String(b.name || ''));
    });

    const counts = {
        total: summaryList.length,
        available: summaryList.filter(d => d.workload_badge === 'Available').length,
        active: summaryList.filter(d => d.workload_badge === 'Active').length,
        heavy_load: summaryList.filter(d => d.workload_badge === 'Heavy Load').length,
        on_backup_rest: summaryList.filter(d => d.workload_badge === 'On Backup / Rest').length
    };

    return { drivers: summaryList, counts };
}

function buildBackupCandidatesList(workloadDrivers, targetRegion = '', excludeDriverId = null) {
    const normTarget = String(targetRegion || '').trim().toLowerCase();
    const hasRegionTarget = Boolean(normTarget && normTarget !== 'all regions' && normTarget !== 'nationwide');
    const excluded = Number(excludeDriverId || 0);

    const eligible = workloadDrivers
        .filter(d => Number(d.id) !== excluded)
        .map(d => {
            const dReg = String(d.assigned_region || '').trim().toLowerCase();
            const exactSameRegion = hasRegionTarget && dReg === normTarget;
            const allRegionsCapable = dReg === 'all regions' || !dReg;
            const inSameRegion = !hasRegionTarget || exactSameRegion || allRegionsCapable;
            const isLightOrAvailable = d.workload_badge === 'Available' || d.workload_badge === 'Active';
            return {
                ...d,
                same_region: exactSameRegion,
                region_eligible: inSameRegion,
                recommended: inSameRegion && isLightOrAvailable
            };
        });

    // Prefer same-region drivers first; if any exist in same region/all regions, surface them first, sorted by fewest pending stops
    eligible.sort((a, b) => {
        if (a.same_region !== b.same_region) return a.same_region ? -1 : 1;
        if (a.region_eligible !== b.region_eligible) return a.region_eligible ? -1 : 1;
        const aRest = a.workload_badge === 'On Backup / Rest' ? 1 : 0;
        const bRest = b.workload_badge === 'On Backup / Rest' ? 1 : 0;
        if (aRest !== bRest) return aRest - bRest;
        if (a.pending_stops !== b.pending_stops) return a.pending_stops - b.pending_stops;
        if (a.completed_total !== b.completed_total) return a.completed_total - b.completed_total;
        return String(a.name || '').localeCompare(String(b.name || ''));
    });

    return eligible;
}

function classifyPriorityMessage(rawText) {
    const text = String(rawText || '').trim();
    if (!text) return null;
    const low = text.toLowerCase();
    if (/\b(sos|roadblock|landslide|impassable|emergency|accident|bridge\s+out|stranded)\b/i.test(low) || low.includes('🚨')) {
        return { tag: 'SOS / Roadblock', severity: 'critical', icon: '🚨' };
    }
    if (low.includes('field delay advisory') || /\b(typhoon|flood|flooded|storm|heavy rain|mechanical|breakdown|delayed|delay report)\b/i.test(low) || low.includes('⚠️')) {
        return { tag: 'Delay Report', severity: 'high', icon: '⚠️' };
    }
    if (/\b(flagged|rejected|re-take|retake|damaged|missing|refused|discrepancy)\b/i.test(low) || low.includes('🚩')) {
        return { tag: 'Flagged Delivery', severity: 'high', icon: '🚩' };
    }
    if (/\[(urgent|important|priority)\]/i.test(low) || /^(urgent|important|priority)\s*[:!-]/i.test(low) || low.includes('🔴')) {
        return { tag: 'Urgent', severity: 'critical', icon: '🔴' };
    }
    return null;
}

async function fetchPriorityMessagesForUser(activeProjectId, authUser) {
    if (!authUser) return { items: [], unreadCount: 0 };
    const userIsDriver = isDriverRole(authUser.role);
    const readRows = await db.query(
        'SELECT channel_id, last_read_message_id FROM chat_channel_reads WHERE user_id = ?',
        [authUser.id]
    );
    const readMap = new Map(readRows.map(r => [Number(r.channel_id), Number(r.last_read_message_id || 0)]));

    // Fetch recent chat messages across ALL regions in active project (and user's direct messages) regardless of region filter
    const recentMsgs = await db.query(
        `SELECT m.id, m.channel_id, m.sender_id, m.message, m.created_at,
                c.name as channel_name, c.type as channel_type, c.region as channel_region, c.dm_key,
                u.name as sender_name, u.role as sender_role, u.assigned_region as sender_region
         FROM chat_messages m
         JOIN chat_channels c ON c.id = m.channel_id
         LEFT JOIN users u ON u.id = m.sender_id
         WHERE (c.project_id = ? AND c.type IN ('all_coordinators', 'region_gc'))
            OR c.type = 'direct'
         ORDER BY m.id DESC
         LIMIT 200`,
        [activeProjectId]
    );

    const priorityItems = [];
    const matchedDelayIds = new Set();

    // Load active unresolved field delays first so chat advisories can be linked to their live incident record
    const activeDelayRows = await db.query(
        `SELECT fd.*, s.school_id as school_dep_id, s.school_name, s.region as school_region,
                u.name as driver_name, u.truck_plate,
                bu.name as backup_driver_name, bu.truck_plate as backup_driver_plate,
                sh.tracking_number, sh.region as shipment_region
         FROM field_delays fd
         LEFT JOIN schools s ON s.id = fd.school_id
         LEFT JOIN users u ON u.id = fd.driver_id
         LEFT JOIN users bu ON bu.id = fd.backup_driver_id
         LEFT JOIN shipments sh ON sh.id = fd.shipment_id
         WHERE fd.project_id = ? AND COALESCE(fd.status, 'Active') != 'Resolved'
         ORDER BY fd.reported_at DESC, fd.id DESC
         LIMIT 25`,
        [activeProjectId]
    );

    const delayByKey = new Map();
    for (const dl of activeDelayRows) {
        const reg = dl.school_region || dl.shipment_region || 'All Regions';
        const k = `${String(reg).toLowerCase()}::${String(dl.reported_at || '').slice(0, 16)}`;
        if (!delayByKey.has(k)) delayByKey.set(k, dl);
    }

    for (const m of recentMsgs) {
        if (m.channel_type === 'all_coordinators' && userIsDriver) continue;
        if (m.channel_type === 'direct') {
            const parts = getDmParticipants(m.dm_key);
            if (parts.length > 0 && !parts.includes(Number(authUser.id))) continue;
        }
        if (String(m.message || '').includes('ISSUE RESOLVED')) continue;
        const cls = classifyPriorityMessage(m.message);
        if (!cls) continue;
        const lastReadId = readMap.get(Number(m.channel_id)) || 0;
        const isUnread = Number(m.id) > lastReadId && Number(m.sender_id) !== Number(authUser.id);
        let linkedDelay = null;
        if (m.message.includes('FIELD DELAY ADVISORY')) {
            const dedupKey = `${String(m.channel_region || '').toLowerCase()}::${String(m.created_at || '').slice(0, 16)}`;
            linkedDelay = delayByKey.get(dedupKey)
                || activeDelayRows.find(d => !matchedDelayIds.has(Number(d.id)) && Number(d.driver_id) === Number(m.sender_id) && String(d.reported_at || '').slice(0, 13) === String(m.created_at || '').slice(0, 13))
                || null;
            if (linkedDelay) matchedDelayIds.add(Number(linkedDelay.id));
        }
        const linkedResStatus = linkedDelay
            ? normalizeResolutionStatus(linkedDelay.resolution_status, linkedDelay.status === 'Resolved' ? 'Resolved' : 'Open')
            : null;
        priorityItems.push({
            id: 'msg-' + m.id,
            message_id: Number(m.id),
            delay_id: linkedDelay ? Number(linkedDelay.id) : null,
            driver_id: linkedDelay ? Number(linkedDelay.driver_id) : (Number(m.sender_id) || null),
            school_name: linkedDelay?.school_name || '',
            school_code: linkedDelay ? (linkedDelay.school_code || linkedDelay.school_dep_id || '') : '',
            category: linkedDelay?.category || '',
            resolution_status: linkedResStatus,
            backup_driver_id: linkedDelay?.backup_driver_id ? Number(linkedDelay.backup_driver_id) : null,
            backup_driver_name: linkedDelay?.backup_driver_name || '',
            backup_driver_plate: linkedDelay?.backup_driver_plate || '',
            resolution_note: linkedDelay ? (linkedDelay.resolution_note || linkedDelay.resolution_notes || '') : '',
            source: linkedDelay ? 'delay' : 'chat',
            channel_id: Number(m.channel_id),
            channel_name: m.channel_type === 'direct' ? (`DM: ${m.sender_name || 'User'}`) : (m.channel_name || 'Operations Chat'),
            channel_type: m.channel_type,
            region: (linkedDelay && (linkedDelay.school_region || linkedDelay.shipment_region)) || m.channel_region || m.sender_region || 'All Regions',
            sender_name: m.sender_name || 'Staff',
            sender_role: m.sender_role || 'Staff',
            message: m.message,
            created_at: m.created_at,
            priority_tag: cls.tag,
            priority_severity: cls.severity,
            priority_icon: cls.icon,
            is_unread: isUnread,
            link: `/messages?channel=${m.channel_id}`
        });
        if (priorityItems.length >= 25) break;
    }

    for (const dl of activeDelayRows) {
        if (matchedDelayIds.has(Number(dl.id))) continue;
        const reg = dl.school_region || dl.shipment_region || 'All Regions';
        const schoolTitle = dl.school_name
            ? `${dl.school_name}${dl.school_code || dl.school_dep_id ? ' (' + (dl.school_code || dl.school_dep_id) + ')' : ''}`
            : (dl.tracking_number || 'Active Field Route');
        const resStatus = normalizeResolutionStatus(dl.resolution_status, dl.status === 'Resolved' ? 'Resolved' : 'Open');
        priorityItems.push({
            id: 'delay-' + dl.id,
            delay_id: Number(dl.id),
            driver_id: Number(dl.driver_id || 0) || null,
            school_name: dl.school_name || '',
            school_code: dl.school_code || dl.school_dep_id || '',
            category: dl.category || '',
            resolution_status: resStatus,
            backup_driver_id: dl.backup_driver_id ? Number(dl.backup_driver_id) : null,
            backup_driver_name: dl.backup_driver_name || '',
            backup_driver_plate: dl.backup_driver_plate || '',
            resolution_note: dl.resolution_note || dl.resolution_notes || '',
            source: 'delay',
            channel_id: null,
            channel_name: reg !== 'All Regions' ? `# ${reg} GC` : 'Dispatch Alerts',
            channel_type: 'delay',
            region: reg,
            sender_name: dl.driver_name || 'Field Driver',
            sender_role: 'Field Driver',
            message: `${dl.category}: ${schoolTitle}${dl.notes ? ' — ' + dl.notes : ''}`,
            created_at: dl.reported_at,
            priority_tag: 'Delay Report',
            priority_severity: 'high',
            priority_icon: getDelayCategoryIcon(dl.category),
            is_unread: true,
            link: '/shipments?tab=Delayed'
        });
    }

    priorityItems.sort((a, b) => {
        if (a.is_unread !== b.is_unread) return a.is_unread ? -1 : 1;
        return String(b.created_at || '').localeCompare(String(a.created_at || ''));
    });

    const trimmed = priorityItems.slice(0, 20);
    const unreadCount = trimmed.filter(x => x.is_unread).length;
    return { items: trimmed, unreadCount };
}

function mapWmoWeatherCode(code) {
    const c = Number(code);
    if (c === 0) return { label: 'Clear Sky', shortLabel: 'Clear', icon: '☀️', category: 'clear', severity: 0 };
    if (c === 1) return { label: 'Mainly Clear', shortLabel: 'Clear', icon: '🌤️', category: 'clear', severity: 0 };
    if (c === 2) return { label: 'Partly Cloudy', shortLabel: 'Cloudy', icon: '⛅', category: 'cloudy', severity: 0 };
    if (c === 3) return { label: 'Cloudy / Overcast', shortLabel: 'Cloudy', icon: '☁️', category: 'cloudy', severity: 0 };
    if (c === 45 || c === 48) return { label: 'Foggy / Misty', shortLabel: 'Fog', icon: '🌫️', category: 'cloudy', severity: 1 };
    if (c === 51 || c === 53) return { label: 'Light Drizzle', shortLabel: 'Drizzle', icon: '🌦️', category: 'rain', severity: 1 };
    if (c === 55 || c === 56 || c === 57) return { label: 'Dense Drizzle', shortLabel: 'Drizzle', icon: '🌧️', category: 'rain', severity: 2 };
    if (c === 61) return { label: 'Light Rain', shortLabel: 'Light Rain', icon: '🌦️', category: 'rain', severity: 1 };
    if (c === 63) return { label: 'Moderate Rain', shortLabel: 'Rain', icon: '🌧️', category: 'rain', severity: 2 };
    if (c === 65 || c === 66 || c === 67) return { label: 'Heavy Rain', shortLabel: 'Heavy Rain', icon: '🌧️', category: 'heavy_rain', severity: 3 };
    if (c === 71 || c === 73 || c === 75 || c === 77) return { label: 'Snow / Sleet', shortLabel: 'Sleet', icon: '❄️', category: 'cloudy', severity: 2 };
    if (c === 80) return { label: 'Light Rain Showers', shortLabel: 'Light Rain', icon: '🌦️', category: 'rain', severity: 1 };
    if (c === 81) return { label: 'Moderate Showers', shortLabel: 'Showers', icon: '🌧️', category: 'rain', severity: 2 };
    if (c === 82 || c === 85 || c === 86) return { label: 'Heavy Rain Showers', shortLabel: 'Heavy Rain', icon: '⛈️', category: 'heavy_rain', severity: 3 };
    if (c === 95) return { label: 'Thunderstorm / Storm Warning', shortLabel: 'Storm', icon: '⛈️', category: 'storm', severity: 4 };
    if (c === 96 || c === 99) return { label: 'Severe Thunderstorm Warning', shortLabel: 'Severe Storm', icon: '⛈️', category: 'storm', severity: 4 };
    return { label: 'Fair Weather', shortLabel: 'Fair', icon: '🌤️', category: 'cloudy', severity: 0 };
}

function formatManilaHourLabel(isoTime) {
    if (!isoTime) return '';
    const m = String(isoTime).match(/T(\d{2}):(\d{2})/);
    if (!m) return String(isoTime);
    const h = Number(m[1]);
    const suffix = h >= 12 ? 'PM' : 'AM';
    const h12 = h % 12 === 0 ? 12 : h % 12;
    return `${h12}:00 ${suffix}`;
}

async function fetchOpenMeteoForecast(rawLat, rawLng) {
    const lat = Number(rawLat);
    const lng = Number(rawLng);
    const cacheKey = `${lat.toFixed(2)},${lng.toFixed(2)}`;
    const nowMs = Date.now();

    const cachedEntry = weatherCache.get(cacheKey);
    if (cachedEntry && (nowMs - cachedEntry.cachedAtMs) < WEATHER_CACHE_TTL_MS) {
        return {
            ...cachedEntry.data,
            cached: true,
            cache_age_seconds: Math.round((nowMs - cachedEntry.cachedAtMs) / 1000)
        };
    }

    const upstreamUrl = `https://api.open-meteo.com/v1/forecast?latitude=${encodeURIComponent(lat.toFixed(4))}&longitude=${encodeURIComponent(lng.toFixed(4))}&current=temperature_2m,precipitation,rain,weather_code,wind_speed_10m&hourly=precipitation_probability,weather_code&forecast_days=1&timezone=Asia%2FManila`;

    const ctrl = new AbortController();
    const timeoutId = setTimeout(() => ctrl.abort(), 8000);
    let resp;
    try {
        resp = await fetch(upstreamUrl, {
            signal: ctrl.signal,
            headers: { 'User-Agent': 'GKE-Logistics-Hub/3.0 (Open-Meteo Weather Proxy)' }
        });
    } finally {
        clearTimeout(timeoutId);
    }

    if (!resp.ok) {
        throw new Error(`Open-Meteo returned HTTP ${resp.status}`);
    }

    const raw = await resp.json();
    const cur = raw?.current || {};
    const hourly = raw?.hourly || {};

    const tempC = Number.isFinite(Number(cur.temperature_2m)) ? Number(Number(cur.temperature_2m).toFixed(1)) : null;
    const precipMm = Number.isFinite(Number(cur.precipitation)) ? Number(Number(cur.precipitation).toFixed(2)) : 0;
    const rainMm = Number.isFinite(Number(cur.rain)) ? Number(Number(cur.rain).toFixed(2)) : 0;
    const windKmh = Number.isFinite(Number(cur.wind_speed_10m)) ? Number(Number(cur.wind_speed_10m).toFixed(1)) : 0;
    const wmoCode = Number.isFinite(Number(cur.weather_code)) ? Number(cur.weather_code) : 0;
    const mapped = mapWmoWeatherCode(wmoCode);

    const hTimes = Array.isArray(hourly.time) ? hourly.time : [];
    const hProbs = Array.isArray(hourly.precipitation_probability) ? hourly.precipitation_probability : [];
    const hCodes = Array.isArray(hourly.weather_code) ? hourly.weather_code : [];

    const curHourPrefix = String(cur.time || '').slice(0, 13); // YYYY-MM-DDTHH
    let currentHourIdx = hTimes.findIndex(t => String(t).startsWith(curHourPrefix));
    if (currentHourIdx < 0) currentHourIdx = 0;

    let maxProb = 0;
    let peakRainTime = hTimes[0] || '';
    let rainyHoursCount = 0;
    let probSum = 0;
    let probCount = 0;
    let worstCode = wmoCode;
    let worstMeta = mapped;

    for (let i = 0; i < hTimes.length; i++) {
        const p = Number(hProbs[i] ?? 0);
        const hc = Number(hCodes[i] ?? 0);
        if (Number.isFinite(p)) {
            probSum += p;
            probCount++;
            if (p >= 50) rainyHoursCount++;
            if (p > maxProb) {
                maxProb = p;
                peakRainTime = hTimes[i];
            }
        }
        const hm = mapWmoWeatherCode(hc);
        if (hm.severity > worstMeta.severity) {
            worstCode = hc;
            worstMeta = hm;
        }
    }

    const currentRainProb = Number.isFinite(Number(hProbs[currentHourIdx]))
        ? Math.round(Number(hProbs[currentHourIdx]))
        : Math.round(maxProb);

    const nextHours = [];
    for (let i = currentHourIdx; i < Math.min(hTimes.length, currentHourIdx + 6); i++) {
        const hm = mapWmoWeatherCode(hCodes[i]);
        nextHours.push({
            time: hTimes[i],
            hour_label: formatManilaHourLabel(hTimes[i]),
            precipitation_probability: Math.round(Number(hProbs[i] ?? 0)),
            weather_code: Number(hCodes[i] ?? 0),
            label: hm.shortLabel,
            icon: hm.icon
        });
    }

    // Severe Rain / Wind / Storm Advisory Detection
    const advisoryReasons = [];
    const effectivePrecip = Math.max(precipMm, rainMm);
    if (effectivePrecip >= 5) {
        advisoryReasons.push(`Heavy precipitation (${effectivePrecip} mm)`);
    }
    if (windKmh >= 40) {
        advisoryReasons.push(`High wind speed (${windKmh} km/h)`);
    }
    if (wmoCode >= 95) {
        advisoryReasons.push(mapped.label);
    } else if (wmoCode === 65 || wmoCode === 82) {
        advisoryReasons.push(mapped.label);
    }

    const isSevere = advisoryReasons.length > 0;
    let advisoryLevel = 'none';
    let advisoryTitle = '';
    if (isSevere) {
        advisoryLevel = 'danger';
        if (wmoCode >= 95) {
            advisoryTitle = 'Thunderstorm / Storm Warning';
        } else if (effectivePrecip >= 5 && windKmh >= 40) {
            advisoryTitle = 'Severe Rain & High Wind Warning';
        } else if (windKmh >= 40) {
            advisoryTitle = 'High Wind Advisory';
        } else {
            advisoryTitle = 'Heavy Rain Advisory';
        }
    } else if (worstMeta.severity >= 3 || maxProb >= 75) {
        advisoryLevel = 'caution';
        advisoryTitle = worstMeta.severity >= 4
            ? `Storm Risk Later (${formatManilaHourLabel(peakRainTime)})`
            : `High Rain Chance Today (${Math.round(maxProb)}%)`;
        advisoryReasons.push(`24h peak rain probability ${Math.round(maxProb)}% around ${formatManilaHourLabel(peakRainTime)}`);
    }

    const payload = {
        ok: true,
        source: 'open-meteo',
        timezone: raw?.timezone || 'Asia/Manila',
        coordinates: {
            lat: Number(lat.toFixed(4)),
            lng: Number(lng.toFixed(4)),
            cache_key: cacheKey
        },
        fetched_at: new Date(nowMs).toISOString(),
        current: {
            time: cur.time || new Date(nowMs).toISOString(),
            temperature_c: tempC,
            precipitation_mm: precipMm,
            rain_mm: rainMm,
            wind_speed_kmh: windKmh,
            weather_code: wmoCode,
            label: mapped.label,
            short_label: mapped.shortLabel,
            icon: mapped.icon,
            category: mapped.category,
            rain_probability: currentRainProb
        },
        forecast_24h: {
            max_rain_probability: Math.round(maxProb),
            avg_rain_probability: probCount > 0 ? Math.round(probSum / probCount) : 0,
            peak_rain_time: peakRainTime,
            peak_rain_hour_label: formatManilaHourLabel(peakRainTime),
            rainy_hours_count: rainyHoursCount,
            worst_weather_code: worstCode,
            worst_label: worstMeta.label,
            worst_icon: worstMeta.icon,
            next_hours: nextHours
        },
        advisory: {
            active: isSevere,
            level: advisoryLevel,
            title: advisoryTitle,
            reasons: advisoryReasons
        },
        cached: false,
        cache_age_seconds: 0
    };

    if (weatherCache.size >= WEATHER_CACHE_MAX_ENTRIES) {
        const oldestKey = weatherCache.keys().next().value;
        if (oldestKey) weatherCache.delete(oldestKey);
    }
    weatherCache.set(cacheKey, { cachedAtMs: nowMs, data: payload });

    return payload;
}

function broadcastChatEvent(eventName, payload) {
    const dataStr = `event: ${eventName}\ndata: ${JSON.stringify(payload)}\n\n`;
    for (const client of chatSseClients) {
        try {
            if (payload.channel_type === 'all_coordinators' && isDriverRole(client.role)) continue;
            if (payload.channel_type === 'direct' && Array.isArray(payload.participant_ids) && !payload.participant_ids.includes(client.userId)) continue;
            if (payload.channel_type !== 'direct' && payload.project_id && Number(client.projectId) !== Number(payload.project_id)) continue;
            client.res.write(dataStr);
        } catch (_) {
            chatSseClients.delete(client);
        }
    }
}

function isUserOnline(lastSeenAt, userId, currentUserId) {
    if (Number(userId) === Number(currentUserId)) return true;
    if (!lastSeenAt) return false;
    const ts = Date.parse(lastSeenAt);
    if (!Number.isFinite(ts)) return false;
    return (Date.now() - ts) <= 65000;
}

function getDmParticipants(dmKey) {
    if (!dmKey || !String(dmKey).startsWith('dm:')) return [];
    return String(dmKey).split(':').slice(1).map(Number).filter(n => Number.isFinite(n) && n > 0);
}

async function findOrCreateDirectChannel(projectId, userAId, userBId) {
    const a = Math.min(Number(userAId), Number(userBId));
    const b = Math.max(Number(userAId), Number(userBId));
    const dmKey = `dm:${a}:${b}`;
    let ch = await db.get("SELECT * FROM chat_channels WHERE type = 'direct' AND dm_key = ? ORDER BY id ASC LIMIT 1", [dmKey]);
    if (!ch) {
        const uA = await db.get('SELECT name FROM users WHERE id = ?', [a]);
        const uB = await db.get('SELECT name FROM users WHERE id = ?', [b]);
        const now = new Date().toISOString();
        const ins = await db.run(
            `INSERT INTO chat_channels (project_id, type, region, name, dm_key, created_at)
             VALUES (?, 'direct', '', ?, ?, ?)`,
            [Number(projectId || 1), `${uA?.name || 'User'} ↔ ${uB?.name || 'User'}`, dmKey, now]
        );
        ch = await db.get('SELECT * FROM chat_channels WHERE id = ?', [ins.lastInsertRowid]);
    }
    return ch;
}

async function markChannelRead(channelId, userId) {
    const maxRow = await db.get('SELECT MAX(id) as max_id FROM chat_messages WHERE channel_id = ?', [channelId]);
    const maxId = Number(maxRow?.max_id || 0);
    const now = new Date().toISOString();
    const existing = await db.get('SELECT id, last_read_message_id FROM chat_channel_reads WHERE channel_id = ? AND user_id = ?', [channelId, userId]);
    if (existing) {
        if (maxId >= Number(existing.last_read_message_id || 0)) {
            await db.run('UPDATE chat_channel_reads SET last_read_message_id = ?, updated_at = ? WHERE id = ?', [maxId, now, existing.id]);
        }
    } else {
        await db.run(
            'INSERT INTO chat_channel_reads (channel_id, user_id, last_read_message_id, updated_at) VALUES (?, ?, ?, ?)',
            [channelId, userId, maxId, now]
        );
    }
    await db.run('UPDATE chat_messages SET is_read = 1 WHERE channel_id = ? AND recipient_id = ? AND is_read = 0', [channelId, userId]);
}

// =========================================================================
// Helpers: Cookies, Body Parsing, JSON/HTML responses, HTML Escaping
// =========================================================================
function parseCookies(req) {
    const out = {};
    const header = req.headers.cookie || '';
    for (const part of header.split(';')) {
        const idx = part.indexOf('=');
        if (idx === -1) continue;
        const k = part.slice(0, idx).trim();
        const v = decodeURIComponent(part.slice(idx + 1).trim());
        out[k] = v;
    }
    return out;
}

function isHttpsRequest(req) {
    const proto = String(req?.headers?.['x-forwarded-proto'] || '').split(',')[0].trim().toLowerCase();
    return proto === 'https' || Boolean(req?.socket?.encrypted);
}

function cookieSecurityAttr(req) {
    return isHttpsRequest(req) ? '; Secure' : '';
}

// Per-school in-flight sync mutex for 100% double-submit idempotency
const driverSyncLocks = new Map();

// Sliding-window per-IP API rate limiter (generous burst capacity for concurrent dashboards, protects against extreme spam)
const API_RATE_WINDOW_MS = 60 * 1000;
const API_RATE_MAX_REQUESTS = 360;
const apiRateBuckets = new Map();

function checkApiRateLimit(req) {
    const ip = String(req.headers['x-forwarded-for'] || req.socket?.remoteAddress || 'local').split(',')[0].trim();
    const now = Date.now();
    if (apiRateBuckets.size > 1000) {
        for (const [k, v] of apiRateBuckets.entries()) {
            if (now - v.windowStart > API_RATE_WINDOW_MS) apiRateBuckets.delete(k);
        }
    }
    let bucket = apiRateBuckets.get(ip);
    if (!bucket || now - bucket.windowStart > API_RATE_WINDOW_MS) {
        bucket = { windowStart: now, count: 0 };
        apiRateBuckets.set(ip, bucket);
    }
    bucket.count++;
    const remaining = Math.max(0, API_RATE_MAX_REQUESTS - bucket.count);
    return { allowed: bucket.count <= API_RATE_MAX_REQUESTS, remaining, resetMs: Math.max(0, API_RATE_WINDOW_MS - (now - bucket.windowStart)) };
}

function haversineDistanceMeters(lat1, lng1, lat2, lng2) {
    const a1 = Number(lat1), o1 = Number(lng1), a2 = Number(lat2), o2 = Number(lng2);
    if (![a1, o1, a2, o2].every(Number.isFinite)) return null;
    if ((a1 === 0 && o1 === 0) || (a2 === 0 && o2 === 0)) return null;
    const R = 6371000;
    const dLat = (a2 - a1) * Math.PI / 180;
    const dLng = (o2 - o1) * Math.PI / 180;
    const s1 = Math.sin(dLat / 2);
    const s2 = Math.sin(dLng / 2);
    const c = s1 * s1 + Math.cos(a1 * Math.PI / 180) * Math.cos(a2 * Math.PI / 180) * s2 * s2;
    return Math.round(2 * R * Math.atan2(Math.sqrt(c), Math.sqrt(Math.max(0, 1 - c))));
}

function computeCrc32(buf) {
    let crc = 0xffffffff;
    for (let i = 0; i < buf.length; i++) {
        crc ^= buf[i];
        for (let j = 0; j < 8; j++) {
            crc = (crc >>> 1) ^ (0xedb88320 & (-(crc & 1)));
        }
    }
    return (crc ^ 0xffffffff) >>> 0;
}

// Pure-Node PKZIP (store mode) archive builder for Photo Archive ZIP exports (zero external deps)
function buildZipBuffer(entries) {
    const localParts = [];
    const centralParts = [];
    let offset = 0;
    const now = new Date();
    const dosTime = ((now.getHours() & 0x1f) << 11) | ((now.getMinutes() & 0x3f) << 5) | ((now.getSeconds() >> 1) & 0x1f);
    const dosDate = (((Math.max(1980, now.getFullYear()) - 1980) & 0x7f) << 9) | (((now.getMonth() + 1) & 0x0f) << 5) | (now.getDate() & 0x1f);

    for (const entry of entries) {
        const nameBuf = Buffer.from(String(entry.name || 'file.bin').replace(/^\/+/, ''), 'utf8');
        const dataBuf = Buffer.isBuffer(entry.data) ? entry.data : Buffer.from(entry.data || '');
        const crc = computeCrc32(dataBuf);

        const localHeader = Buffer.alloc(30);
        localHeader.writeUInt32LE(0x04034b50, 0);
        localHeader.writeUInt16LE(20, 4);
        localHeader.writeUInt16LE(0, 6);
        localHeader.writeUInt16LE(0, 8);
        localHeader.writeUInt16LE(dosTime, 10);
        localHeader.writeUInt16LE(dosDate, 12);
        localHeader.writeUInt32LE(crc, 14);
        localHeader.writeUInt32LE(dataBuf.length, 18);
        localHeader.writeUInt32LE(dataBuf.length, 22);
        localHeader.writeUInt16LE(nameBuf.length, 26);
        localHeader.writeUInt16LE(0, 28);
        localParts.push(localHeader, nameBuf, dataBuf);

        const centralHeader = Buffer.alloc(46);
        centralHeader.writeUInt32LE(0x02014b50, 0);
        centralHeader.writeUInt16LE(20, 4);
        centralHeader.writeUInt16LE(20, 6);
        centralHeader.writeUInt16LE(0, 8);
        centralHeader.writeUInt16LE(0, 10);
        centralHeader.writeUInt16LE(dosTime, 12);
        centralHeader.writeUInt16LE(dosDate, 14);
        centralHeader.writeUInt32LE(crc, 16);
        centralHeader.writeUInt32LE(dataBuf.length, 20);
        centralHeader.writeUInt32LE(dataBuf.length, 24);
        centralHeader.writeUInt16LE(nameBuf.length, 28);
        centralHeader.writeUInt16LE(0, 30);
        centralHeader.writeUInt16LE(0, 32);
        centralHeader.writeUInt16LE(0, 34);
        centralHeader.writeUInt16LE(0, 36);
        centralHeader.writeUInt32LE(0, 38);
        centralHeader.writeUInt32LE(offset, 42);
        centralParts.push(centralHeader, nameBuf);

        offset += localHeader.length + nameBuf.length + dataBuf.length;
    }

    const centralBuf = Buffer.concat(centralParts);
    const eocd = Buffer.alloc(22);
    eocd.writeUInt32LE(0x06054b50, 0);
    eocd.writeUInt16LE(0, 4);
    eocd.writeUInt16LE(0, 6);
    eocd.writeUInt16LE(entries.length, 8);
    eocd.writeUInt16LE(entries.length, 10);
    eocd.writeUInt32LE(centralBuf.length, 12);
    eocd.writeUInt32LE(offset, 16);
    eocd.writeUInt16LE(0, 20);
    return Buffer.concat([...localParts, centralBuf, eocd]);
}

function readRawBody(req, maxBytes = 35 * 1024 * 1024) {
    return new Promise((resolve, reject) => {
        const chunks = [];
        let total = 0;
        req.on('data', chunk => {
            total += chunk.length;
            if (total > maxBytes) {
                const err = new Error('Request payload exceeds maximum allowed size.');
                err.statusCode = 413;
                reject(err);
                req.destroy();
                return;
            }
            chunks.push(chunk);
        });
        req.on('end', () => resolve(Buffer.concat(chunks)));
        req.on('error', reject);
    });
}

async function readJsonBody(req) {
    const buf = await readRawBody(req);
    if (!buf.length) return {};
    try {
        const parsed = JSON.parse(buf.toString('utf8'));
        if (parsed === null || typeof parsed !== 'object' || Array.isArray(parsed)) {
            const err = new Error('Request body must be a valid JSON object.');
            err.statusCode = 400;
            throw err;
        }
        return parsed;
    } catch (e) {
        if (e.statusCode) throw e;
        const err = new Error('Invalid JSON request payload.');
        err.statusCode = 400;
        throw err;
    }
}

function sendJson(res, data, status = 200, extraHeaders = {}) {
    res.writeHead(status, { 'Content-Type': 'application/json; charset=utf-8', ...extraHeaders });
    res.end(JSON.stringify(data));
}

function sendHtml(res, html, status = 200, extraHeaders = {}) {
    res.writeHead(status, { 'Content-Type': 'text/html; charset=utf-8', ...extraHeaders });
    res.end(html);
}

function redirect(res, location, status = 302) {
    res.writeHead(status, { Location: location });
    res.end();
}

function escHtml(s) {
    return String(s ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function sanitizeUser(u) {
    if (!u) return null;
    const { password_hash, ...safe } = u;
    const effectivePermissions = resolveUserPermissions(safe);
    const hasCustomPermissions = safe.permissions !== null && safe.permissions !== undefined && safe.permissions !== '';
    const cleanTitle = safe.role_title ? String(safe.role_title).trim() : null;
    return {
        ...safe,
        role_title: cleanTitle,
        display_role: cleanTitle || safe.role || 'Staff',
        permissions: effectivePermissions,
        has_custom_permissions: hasCustomPermissions,
        permissions_granted_count: countGrantedPermissions(effectivePermissions),
        permissions_total_count: ALL_PERMISSION_KEYS.length
    };
}

function getPermissionLabel(key) {
    const def = PERMISSION_DEFINITIONS.find(p => p.key === key);
    return def ? def.label : key;
}

function requireApiPermission(res, authUser, permKeys) {
    const keys = Array.isArray(permKeys) ? permKeys : [permKeys];
    if (hasAnyPermission(authUser, keys)) return true;
    const labels = keys.map(k => `${getPermissionLabel(k)} (${k})`).join(' or ');
    sendJson(res, {
        error: `Access denied. Required permission: ${labels}.`,
        required_permissions: keys
    }, 403);
    return false;
}

function getFirstAllowedPageForUser(authUser) {
    if (!authUser) return { path: '/login', label: 'Sign In' };
    if (isDriverRole(authUser.role)) return { path: '/driver/pwa', label: 'Open Driver Portal' };
    if (hasPermission(authUser, 'view_dashboard')) return { path: '/dashboard', label: 'Go to Dashboard' };
    if (hasPermission(authUser, 'view_pod_audit')) return { path: '/pod-audit', label: 'Go to POD Photo Audit' };
    if (hasPermission(authUser, 'export_reports')) return { path: '/reports/pdf-collage', label: 'Go to PDF Collage Reports' };
    if (hasPermission(authUser, 'manage_shipments')) return { path: '/shipments', label: 'Go to Shipments' };
    if (hasPermission(authUser, 'manage_routes')) return { path: '/routes', label: 'Go to Route Planner' };
    if (hasPermission(authUser, 'manage_vehicles')) return { path: '/vehicles', label: 'Go to Fleet Vehicles' };
    if (hasPermission(authUser, 'view_messages')) return { path: '/messages', label: 'Go to Operations Chat' };
    if (hasPermission(authUser, 'manage_users')) return { path: '/admin/users', label: 'Go to Users & Roles' };
    return { path: '/login', label: 'Return to Sign In' };
}

function sendForbiddenPage(res, authUser, projectCtx, permKeys, featureName) {
    const keys = Array.isArray(permKeys) ? permKeys : [permKeys];
    const fallback = getFirstAllowedPageForUser(authUser);
    const html = renderView('errors/forbidden.blade.php', {
        deniedFeature: escHtml(featureName || 'this module'),
        userDisplayRole: escHtml(authUser?.display_role || authUser?.role_title || authUser?.role || 'Staff'),
        requiredPermission: escHtml(keys.join(' / ')),
        fallbackPath: fallback.path,
        fallbackLabel: escHtml(fallback.label)
    }, authUser, projectCtx);
    return sendHtml(res, html, 403);
}

function isDriverRole(role) {
    const r = String(role || '').trim().toLowerCase();
    return r === 'driver' || r === 'field driver';
}

async function getSessionUser(req) {
    const cookies = parseCookies(req);
    const token = cookies.gke_session;
    if (!token) return null;
    const row = await db.get(
        `SELECT u.*, s.active_project_id as session_project_id, s.token as session_token
         FROM sessions s
         JOIN users u ON u.id = s.user_id
         WHERE s.token = ? AND s.expires_at > ?`,
        [token, new Date().toISOString()]
    );
    return sanitizeUser(row);
}

function userCanAccessProject(authUser, projectId) {
    if (!authUser) return true;
    if (authUser.role === 'Super Admin') return true;
    const allowed = String(authUser.allowed_projects || 'ALL').trim();
    if (!allowed || allowed.toUpperCase() === 'ALL') return true;
    const ids = allowed.split(',').map(s => Number(s.trim())).filter(Boolean);
    if (ids.length === 0) return true;
    return ids.includes(Number(projectId)) || Number(authUser.project_id) === Number(projectId);
}

async function getProjectsWithStats(authUser = null) {
    const rows = await db.query(
        `SELECT p.*,
            (SELECT COUNT(*) FROM schools s WHERE s.project_id = p.id) as school_count,
            (SELECT COUNT(DISTINCT s.region) FROM schools s WHERE s.project_id = p.id AND s.region IS NOT NULL AND s.region != '') as region_count,
            (SELECT SUM(CASE WHEN s.delivery_status IN ('Done','Delivered','Completed') THEN 1 ELSE 0 END) FROM schools s WHERE s.project_id = p.id) as done_count
         FROM projects p
         ORDER BY p.id ASC`
    );
    return rows
        .map(p => ({
            ...p,
            quotation_date: formatDateOnly(p.quotation_date),
            transaction_date: formatDateOnly(p.transaction_date),
            target_completion_date: formatDateOnly(p.target_completion_date),
            lot_schema: parseJsonSafe(p.lot_schema, []),
            regions_json: parseJsonSafe(p.regions_json, []),
            school_count: Number(p.school_count || 0),
            region_count: Number(p.region_count || 0),
            done_count: Number(p.done_count || 0)
        }))
        .filter(p => userCanAccessProject(authUser, p.id));
}

function enrichSchoolDynamicLots(s) {
    if (!s) return s;
    const alloc = parseJsonSafe(s.lot_allocations, {});
    const assignedLabel = formatAssignedLots({ ...s, lot_allocations: alloc });
    return {
        ...s,
        lot_allocations: alloc,
        assigned_lots_label: assignedLabel,
        lot_no: assignedLabel
    };
}

function parseManualLotsInput(rawLots, totalCartons = 0) {
    const safeTotal = Number.isFinite(Number(totalCartons)) ? Math.max(0, Math.round(Number(totalCartons))) : 0;
    if (rawLots && typeof rawLots === 'object' && !Array.isArray(rawLots)) {
        const alloc = {};
        let sum = 0;
        for (const [k, v] of Object.entries(rawLots)) {
            const key = normalizeLotKey(k);
            const qty = Math.max(0, Math.round(Number(v || 0)));
            if (key && qty > 0) {
                alloc[key] = qty;
                sum += qty;
            }
        }
        const label = Object.keys(alloc).length > 0 ? formatDynamicAssignedLots(alloc, '') : '';
        return {
            lotAllocations: alloc,
            assignedLotsLabel: label,
            totalCartons: safeTotal > 0 ? safeTotal : sum
        };
    }

    const text = String(rawLots || '').trim();
    if (!text) {
        return { lotAllocations: {}, assignedLotsLabel: '', totalCartons: safeTotal };
    }

    const parts = text.split(/[,;&|\n]+/).map(p => p.trim()).filter(Boolean);
    const parsedEntries = [];
    for (const part of parts) {
        let keyPart = part;
        let qty = null;
        const colonMatch = part.match(/^(.+?)\s*[:=]\s*(\d+)\s*(?:ctns?|cartons?|boxes?|pcs?)?$/i);
        const parenMatch = part.match(/^(.+?)\s*\(\s*(\d+)\s*(?:ctns?|cartons?|boxes?|pcs?)?\s*\)$/i);
        if (colonMatch) {
            keyPart = colonMatch[1].trim();
            qty = Number(colonMatch[2]);
        } else if (parenMatch) {
            keyPart = parenMatch[1].trim();
            qty = Number(parenMatch[2]);
        }
        const key = normalizeLotKey(keyPart);
        if (key) {
            parsedEntries.push({ key, qty: Number.isFinite(qty) && qty > 0 ? Math.round(qty) : null });
        }
    }

    if (parsedEntries.length === 0) {
        return { lotAllocations: {}, assignedLotsLabel: '', totalCartons: safeTotal };
    }

    // Deduplicate keys preserving order
    const uniqueEntries = [];
    const seen = new Set();
    for (const entry of parsedEntries) {
        if (!seen.has(entry.key)) {
            seen.add(entry.key);
            uniqueEntries.push(entry);
        }
    }

    const hasExplicitQty = uniqueEntries.some(e => e.qty !== null);
    const alloc = {};
    let explicitSum = 0;

    if (hasExplicitQty) {
        for (const e of uniqueEntries) {
            const q = e.qty !== null ? e.qty : 1;
            alloc[e.key] = q;
            explicitSum += q;
        }
    } else if (safeTotal >= uniqueEntries.length) {
        const base = Math.floor(safeTotal / uniqueEntries.length);
        let rem = safeTotal % uniqueEntries.length;
        for (const e of uniqueEntries) {
            alloc[e.key] = base + (rem > 0 ? 1 : 0);
            if (rem > 0) rem--;
        }
    } else {
        for (const e of uniqueEntries) {
            alloc[e.key] = 1;
        }
    }

    const label = formatDynamicAssignedLots(alloc, text.toUpperCase());
    return {
        lotAllocations: alloc,
        assignedLotsLabel: label,
        totalCartons: safeTotal > 0 ? safeTotal : explicitSum
    };
}

async function resolveActiveProject(req, url, authUser = null) {
    const cookies = parseCookies(req);
    const projects = await getProjectsWithStats(authUser);
    if (projects.length === 0) {
        return {
            activeProject: {
                id: 1,
                code: 'SME2',
                name: 'SME 2 - Science & Math Equipment',
                client_name: 'Department of Education (DepEd)',
                contract_no: '2025-BLR4(001)-BVI-CB002-C171, C173 & C174',
                cargo_type: 'Science & Math Equipment',
                status: 'Active',
                school_count: 0,
                region_count: 0,
                done_count: 0
            },
            projects: []
        };
    }

    const candidates = [
        url.searchParams.get('project_id'),
        req.headers['x-project-id'],
        cookies.gke_project_id,
        authUser?.session_project_id,
        authUser?.project_id
    ].map(v => Number(v)).filter(v => Number.isFinite(v) && v > 0);

    for (const cid of candidates) {
        const match = projects.find(p => Number(p.id) === cid);
        if (match) return { activeProject: match, projects };
    }
    return { activeProject: projects[0], projects };
}

function generateProjectCode(name, customCode = '') {
    const base = String(customCode || name || 'PRJ')
        .toUpperCase()
        .replace(/[^A-Z0-9]+/g, '')
        .slice(0, 12);
    return base || ('PRJ' + Date.now().toString().slice(-4));
}

// =========================================================================
// View Rendering Engine
// =========================================================================
function renderView(viewPath, data = {}, authUser = null, projectCtx = null) {
    const fullPath = path.join(__dirname, 'resources', 'views', viewPath);
    if (!fs.existsSync(fullPath)) return `<h1>404 View Not Found: ${escHtml(viewPath)}</h1>`;

    let content = fs.readFileSync(fullPath, 'utf8');
    const safeUserJson = JSON.stringify(authUser || null).replace(/</g, '\\u003c');
    const safeProjectJson = JSON.stringify(projectCtx?.activeProject || null).replace(/</g, '\\u003c');
    const safeProjectsJson = JSON.stringify(projectCtx?.projects || []).replace(/</g, '\\u003c');
    const mergedData = {
        ...data,
        authUserJson: safeUserJson,
        activeProjectJson: safeProjectJson,
        projectsJson: safeProjectsJson
    };

    // Standalone views (Login, Driver Login, Driver PWA, 2-Page PDF Collage print sheet)
    if (viewPath.startsWith('driver/') || viewPath === 'reports/pdf-collage.blade.php' || viewPath.startsWith('auth/')) {
        return content.replace(/\{\{\s*\$([a-zA-Z0-9_]+)\s*\?\?\s*([^\}]+)\}\}/g, (m, varName, fallback) => {
            if (mergedData[varName] !== undefined) return String(mergedData[varName]);
            return fallback.replace(/^['"]|['"]$/g, '').trim();
        });
    }

    const layoutPath = path.join(__dirname, 'resources', 'views', 'layouts', 'admin.blade.php');
    let layout = fs.readFileSync(layoutPath, 'utf8');

    const titleMatch = content.match(/@section\('title',\s*'([^']+)'\)/);
    const title = titleMatch ? titleMatch[1] : (data.title || 'Dashboard');

    const pageTitleMatch = content.match(/@section\('page_title',\s*'([^']+)'\)/);
    const pageTitle = pageTitleMatch ? pageTitleMatch[1] : (data.page_title || title);

    const bodyMatch = content.match(/@section\('content'\)([\s\S]*?)@endsection/);
    let body = bodyMatch ? bodyMatch[1] : content;

    body = body.replace(/\{\{\s*\$([a-zA-Z0-9_]+)\s*\?\?\s*([^\}]+)\}\}/g, (m, varName, fallback) => {
        if (mergedData[varName] !== undefined) return String(mergedData[varName]);
        return fallback.replace(/^['"]|['"]$/g, '').trim();
    });

    layout = layout.replace(/\{\{\s*\$authUserJson\s*\?\?\s*([^\}]+)\}\}/g, safeUserJson);
    layout = layout.replace(/\{\{\s*\$activeProjectJson\s*\?\?\s*([^\}]+)\}\}/g, safeProjectJson);
    layout = layout.replace(/\{\{\s*\$projectsJson\s*\?\?\s*([^\}]+)\}\}/g, safeProjectsJson);
    if (authUser) {
        layout = layout.replace(/<!--@perm:([a-z0-9_|]+)-->([\s\S]*?)<!--\/@perm-->/g, (m, keysStr, inner) => {
            const keys = keysStr.split('|').filter(Boolean);
            return hasAnyPermission(authUser, keys) ? inner : '';
        });
    }
    layout = layout.replace(/@yield\('title',\s*'([^']+)'\)/g, title);
    layout = layout.replace(/@yield\('page_title',\s*'([^']+)'\)/g, pageTitle);
    layout = layout.replace(/@yield\('content'\)/g, body);

    return layout;
}

// =========================================================================
// Dynamic 2-Page PDF Collage Builder (Exact REGION 12-COLLAGE.pdf Layout)
// =========================================================================
function parseImageDataUri(dataUri) {
    const raw = String(dataUri || '').trim();
    const match = raw.match(/^data:image\/([a-zA-Z0-9.+-]+);base64,([A-Za-z0-9+/=\s]+)$/);
    if (!match) return null;
    let subType = match[1].toLowerCase();
    if (subType === 'jpg') subType = 'jpeg';
    const allowed = new Set(['jpeg', 'png', 'webp', 'gif', 'svg+xml']);
    if (!allowed.has(subType)) return null;
    const cleanB64 = match[2].replace(/\s+/g, '');
    const buffer = Buffer.from(cleanB64, 'base64');
    if (!buffer.length) return null;
    return {
        mime: `image/${subType}`,
        buffer,
        normalizedUri: `data:image/${subType};base64,${cleanB64}`
    };
}

function buildPodPhotoImageUrl(photo) {
    const v = encodeURIComponent(String(photo?.captured_at || photo?.id || '1'));
    return `/api/v1/pod-photos/${photo.id}/image?v=${v}`;
}

function resolvePodPhoto(photo, school, delivery = null, opts = {}) {
    const rawPath = String(photo?.watermarked_path || '').trim();
    const embedDataUri = Boolean(opts.embedDataUri);

    // 1. Persisted Base64 photo stored directly in PostgreSQL / SQLite
    if (rawPath === '__DB_BASE64__' || rawPath.startsWith('data:image/')) {
        if (embedDataUri && rawPath.startsWith('data:image/')) {
            return {
                ...photo,
                watermarked_path: rawPath,
                storage_mode: 'db_base64',
                is_missing: false,
                is_mock: false
            };
        }
        return {
            ...photo,
            watermarked_path: photo?.id ? buildPodPhotoImageUrl(photo) : rawPath,
            storage_mode: 'db_base64',
            is_missing: false,
            is_mock: false
        };
    }

    // 2. Legacy local-disk upload path (/uploads/...): NEVER silently substitute a mock SVG if missing on Render!
    if (rawPath.startsWith('/uploads/')) {
        const safeRel = path.normalize(rawPath).replace(/^(\.\.(\/|\\|$))+/, '');
        const absFile = path.join(__dirname, 'public', safeRel);
        if (fs.existsSync(absFile) && fs.statSync(absFile).isFile()) {
            return {
                ...photo,
                watermarked_path: photo?.id ? buildPodPhotoImageUrl(photo) : rawPath,
                storage_mode: 'legacy_disk',
                is_missing: false,
                is_mock: false
            };
        }
        return {
            ...photo,
            watermarked_path: '',
            storage_mode: 'missing_upload',
            is_missing: true,
            is_mock: false,
            missing_reason: 'Uploaded photo missing from ephemeral disk storage — driver re-capture required.'
        };
    }

    // 3. Intentional seeded demo mock assets (/assets/pod-mock/* or empty placeholder on demo records)
    return {
        ...photo,
        watermarked_path: buildDynamicPodPhotoDataUri(photo?.slot_code || 'DEL-1', school, delivery),
        storage_mode: 'demo_mock',
        is_missing: false,
        is_mock: true
    };
}

async function buildCollageViewData(idParam, activeProjectId = 1) {
    let delivery = null;
    let school = null;
    const rawParam = String(idParam || '').trim();
    const pid = Number(activeProjectId || 1);

    if (rawParam) {
        // 1. If 6+ digits (DepEd School ID), look up strictly within the active project workspace
        if (/^\d{6,}$/.test(rawParam)) {
            school = await db.get('SELECT * FROM schools WHERE project_id = ? AND school_id = ?', [pid, rawParam]);
            if (school) {
                delivery = await db.get('SELECT * FROM deliveries WHERE project_id = ? AND school_id = ? ORDER BY id DESC LIMIT 1', [pid, school.id]);
            }
        }
        // 2. Try lookup by delivery numeric ID strictly within the active project workspace
        if (!school && /^\d+$/.test(rawParam)) {
            delivery = await db.get(
                `SELECT d.* FROM deliveries d
                 JOIN schools s ON s.id = d.school_id
                 WHERE d.id = ? AND s.project_id = ?`,
                [Number(rawParam), pid]
            );
            if (delivery) {
                school = await db.get('SELECT * FROM schools WHERE id = ? AND project_id = ?', [delivery.school_id, pid]);
            }
        }
        // 3. Fallback lookup by school_id string strictly within the active project workspace
        if (!school) {
            school = await db.get('SELECT * FROM schools WHERE project_id = ? AND school_id = ?', [pid, rawParam]);
            if (school) {
                delivery = await db.get('SELECT * FROM deliveries WHERE project_id = ? AND school_id = ? ORDER BY id DESC LIMIT 1', [pid, school.id]);
            }
        }
    }

    // Strict active-project fallback ONLY (never leak SME 2 schools into MEXICO / Textbooks!)
    if (!school && !rawParam) {
        delivery = await db.get(
            `SELECT d.* FROM deliveries d
             JOIN schools s ON s.id = d.school_id
             WHERE s.project_id = ? ORDER BY d.id ASC LIMIT 1`,
            [pid]
        );
        if (delivery) {
            school = await db.get('SELECT * FROM schools WHERE id = ? AND project_id = ?', [delivery.school_id, pid]);
        }
        if (!school) {
            school = await db.get('SELECT * FROM schools WHERE project_id = ? ORDER BY id ASC LIMIT 1', [pid]);
        }
    }

    if (!school) {
        return null;
    }

    const project = await db.get('SELECT * FROM projects WHERE id = ?', [pid]);

    // Fetch uploaded photos for this delivery and merge with school-specific dynamic SVG data URIs
    const photos = delivery
        ? await db.query('SELECT * FROM pod_photos WHERE delivery_id = ? ORDER BY slot_code ASC', [delivery.id])
        : [];

    const dynamicSet = buildDynamicSchoolPodPhotos(school, delivery);
    const delBySlot = new Map(
        photos
            .filter(p => p.section === 'delivery')
            .map(p => [String(p.slot_code || '').toUpperCase(), resolvePodPhoto(p, school, delivery, { embedDataUri: true })])
    );
    const idBySlot = new Map(
        photos
            .filter(p => p.section === 'signatory_id')
            .map(p => [String(p.slot_code || '').toUpperCase(), resolvePodPhoto(p, school, delivery, { embedDataUri: true })])
    );

    const finalDelPhotos = dynamicSet.deliveryPhotos.map(slot => delBySlot.get(slot.slot_code) || slot);
    const finalIdPhotos = dynamicSet.idPhotos.map(slot => idBySlot.get(slot.slot_code) || slot);

    const renderMissingCellHtml = (p) => `
            <div style="width:100%;height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:12px;text-align:center;background:#fef2f2;color:#991b1b;font-family:sans-serif;">
                <div style="font-size:11px;font-weight:900;letter-spacing:0.04em;text-transform:uppercase;">Missing Photo (${escHtml(p.slot_code || 'POD')})</div>
                <div style="font-size:9px;margin-top:4px;color:#b91c1c;">${escHtml(p.missing_reason || 'Original upload unavailable — driver re-capture required.')}</div>
            </div>
    `;

    const deliveryPhotosHtml = finalDelPhotos.map(p => `
        <div class="delivery-photo-cell">
            ${p.is_missing || !p.watermarked_path
                ? renderMissingCellHtml(p)
                : `<img src="${escHtml(p.watermarked_path)}" alt="${escHtml(p.slot_label)}" />`}
        </div>
    `).join('\n');

    const signatoryIdPhotosHtml = finalIdPhotos.map((p, idx) => {
        const isThirdCentered = finalIdPhotos.length === 3 && idx === 2;
        return `
        <div class="id-photo-cell ${isThirdCentered ? 'span-center' : ''}">
            ${p.is_missing || !p.watermarked_path
                ? renderMissingCellHtml(p)
                : `<img src="${escHtml(p.watermarked_path)}" alt="${escHtml(p.slot_label)}" />`}
        </div>
        `;
    }).join('\n');

    const schoolName = (school?.school_name || 'NEW BUENAVISTA ELEMENTARY SCHOOL').toUpperCase();
    const schoolId = school?.school_id || '130774';
    const regionStr = (school?.region || 'REGION XII').toUpperCase();
    const muniStr = (school?.municipality || 'SURALLAH').toUpperCase();
    const divStr = (school?.division || 'SOUTH COTABATO').toUpperCase();
    const projectCode = (project?.code || 'SME2').toUpperCase();
    const projectName = (project?.name || 'SME 2 - SCIENCE & MATH EQUIPMENT').toUpperCase();
    const clientName = (project?.client_name || 'DEPARTMENT OF EDUCATION (DEPED)').toUpperCase();
    const contractStr = (school?.contract_no || project?.contract_no || '').toUpperCase();
    const lotLine = formatAssignedLots(school || {});
    const schoolWithLots = enrichSchoolDynamicLots(school);

    const receiverName = (delivery?.recipient_name || school?.received_by || school?.contact_person || 'PROPERTY CUSTODIAN').toUpperCase();
    const receiverPosition = (delivery?.recipient_designation || school?.received_position || school?.contact_position || 'PROPERTY CUSTODIAN').toUpperCase();
    const receiverContact = delivery?.recipient_contact || school?.received_contact || school?.contact_number || '';
    const dateReceived = school?.date_received || (delivery?.delivered_at ? String(delivery.delivered_at).slice(0, 10) : '');

    return {
        schoolName: escHtml(schoolName),
        schoolId: escHtml(schoolId),
        projectCode: escHtml(projectCode),
        projectName: escHtml(projectName),
        clientName: escHtml(clientName),
        logoDataUri: getGkeLogoDataUri() || '/images/cleangkelogo.png',
        line1: escHtml(schoolName),
        line2: escHtml(`SCHOOL ID: ${schoolId}`),
        line3: escHtml(`REGION: ${regionStr} (${muniStr}, ${divStr})`),
        line4: escHtml(`CONTRACT NO.: ${contractStr || projectCode}`),
        line5: escHtml(schoolWithLots?.assigned_lots_label || lotLine),
        receiverName: escHtml(receiverName),
        receiverPosition: escHtml(receiverPosition),
        receiverContact: escHtml(receiverContact),
        dateReceived: escHtml(dateReceived),
        deliveryPhotosHtml,
        signatoryIdPhotosHtml
    };
}

// =========================================================================
// HTTP Request Handler
// =========================================================================
async function handleRequest(req, res) {
    const url = new URL(req.url, `http://${req.headers.host || 'localhost'}`);
    const pathname = url.pathname;
    const method = req.method;

    if (pathname === '/favicon.ico') {
        res.writeHead(204);
        return res.end();
    }

    // ---------------------------------------------------------------------
    // Production Health Check Endpoint (/health — Render / Load Balancer Ready)
    // ---------------------------------------------------------------------
    if (pathname === '/health' && (method === 'GET' || method === 'HEAD')) {
        try {
            await db.get('SELECT 1 as ok');
            if (method === 'HEAD') {
                res.writeHead(200, { 'Cache-Control': 'no-store' });
                return res.end();
            }
            const mem = process.memoryUsage();
            return sendJson(res, {
                ok: true,
                status: 'healthy',
                db: db.dialect,
                uptime_sec: Math.round(process.uptime()),
                memory_rss_mb: Number((mem.rss / 1024 / 1024).toFixed(1)),
                heap_used_mb: Number((mem.heapUsed / 1024 / 1024).toFixed(1)),
                timestamp: new Date().toISOString()
            }, 200, { 'Cache-Control': 'no-store' });
        } catch (err) {
            if (method === 'HEAD') {
                res.writeHead(503, { 'Cache-Control': 'no-store' });
                return res.end();
            }
            return sendJson(res, {
                ok: false,
                status: 'degraded',
                db: db.dialect,
                error: err?.message || 'Database health check failed',
                timestamp: new Date().toISOString()
            }, 503, { 'Cache-Control': 'no-store' });
        }
    }

    // ---------------------------------------------------------------------
    // PWA Service Worker & Web Manifest (/sw.js, /manifest.webmanifest)
    // ---------------------------------------------------------------------
    if (pathname === '/sw.js' && method === 'GET') {
        const swPath = path.join(__dirname, 'public', 'sw.js');
        if (fs.existsSync(swPath)) {
            res.writeHead(200, {
                'Content-Type': 'application/javascript; charset=utf-8',
                'Cache-Control': 'no-cache, no-store, must-revalidate',
                'Service-Worker-Allowed': '/'
            });
            return fs.createReadStream(swPath).pipe(res);
        }
        res.writeHead(404);
        return res.end('Service Worker not found');
    }

    if ((pathname === '/manifest.webmanifest' || pathname === '/manifest.json') && method === 'GET') {
        const manifestPath = path.join(__dirname, 'public', 'manifest.webmanifest');
        if (fs.existsSync(manifestPath)) {
            res.writeHead(200, {
                'Content-Type': pathname.endsWith('.json') ? 'application/json; charset=utf-8' : 'application/manifest+json; charset=utf-8',
                'Cache-Control': 'public, max-age=3600'
            });
            return fs.createReadStream(manifestPath).pipe(res);
        }
        res.writeHead(404);
        return res.end('Manifest not found');
    }

    // ---------------------------------------------------------------------
    // Static Brand Logo & Public Images (/images/cleangkelogo.png, /cleangkelogo.png, /images/*, /assets/*, /uploads/*)
    // ---------------------------------------------------------------------
    if ((pathname === '/images/cleangkelogo.png' || pathname === '/cleangkelogo.png' || pathname === '/gkelogo.jpg' || pathname === '/images/gkelogo.jpg') && method === 'GET') {
        const logoPath = locateGkeLogoPath();
        if (logoPath) {
            const ext = path.extname(logoPath).toLowerCase();
            const mime = ext === '.png' ? 'image/png' : (ext === '.webp' ? 'image/webp' : 'image/jpeg');
            res.writeHead(200, { 'Content-Type': mime, 'Cache-Control': 'public, max-age=86400' });
            return fs.createReadStream(logoPath).pipe(res);
        }
        res.writeHead(404);
        return res.end('Logo not found');
    }

    if (pathname.startsWith('/assets/') || pathname.startsWith('/uploads/') || pathname.startsWith('/images/')) {
        const safeRel = path.normalize(pathname).replace(/^(\.\.(\/|\\|$))+/, '');
        const filePath = path.join(__dirname, 'public', safeRel);
        if (fs.existsSync(filePath) && fs.statSync(filePath).isFile()) {
            const ext = path.extname(filePath).toLowerCase();
            const mimeMap = {
                '.css': 'text/css',
                '.js': 'application/javascript',
                '.svg': 'image/svg+xml',
                '.png': 'image/png',
                '.jpg': 'image/jpeg',
                '.jpeg': 'image/jpeg',
                '.webp': 'image/webp',
                '.json': 'application/json'
            };
            res.writeHead(200, { 'Content-Type': mimeMap[ext] || 'application/octet-stream', 'Cache-Control': 'public, max-age=3600' });
            return fs.createReadStream(filePath).pipe(res);
        }
        res.writeHead(404);
        return res.end('Asset not found');
    }

    const authUser = await getSessionUser(req);

    // ---------------------------------------------------------------------
    // Public API: Ping, Public Projects List (for /login) & Auth
    // ---------------------------------------------------------------------
    if (pathname === '/api/v1/ping' && method === 'GET') {
        const cnt = await db.get('SELECT COUNT(*) as c FROM schools');
        const projCnt = await db.get('SELECT COUNT(*) as c FROM projects');
        return sendJson(res, {
            status: 'online',
            dialect: db.dialect,
            connection: db.connectionInfo,
            total_schools: Number(cnt?.c || 0),
            total_projects: Number(projCnt?.c || 0),
            server_time: new Date().toISOString()
        });
    }

    if (pathname === '/api/v1/projects/public' && method === 'GET') {
        const projects = await getProjectsWithStats(null);
        return sendJson(res, {
            projects: projects.filter(p => p.status !== 'Archived').map(p => ({
                id: p.id,
                code: p.code,
                name: p.name,
                client_name: p.client_name,
                contract_no: p.contract_no,
                cargo_type: p.cargo_type,
                school_count: p.school_count,
                region_count: p.region_count
            }))
        });
    }

    if (pathname === '/api/v1/auth/login' && method === 'POST') {
        try {
            const { email, identifier, password, remember, app_mode, project_id } = await readJsonBody(req);
            const loginId = String(identifier || email || '').trim();
            if (!loginId || !password) return sendJson(res, { error: 'Driver ID / Email and password are required.' }, 400);
            const user = await db.get(
                'SELECT * FROM users WHERE LOWER(email) = LOWER(?) OR LOWER(COALESCE(license_no, \'\')) = LOWER(?)',
                [loginId, loginId]
            );
            if (!user || !verifyPassword(password, user.password_hash)) {
                return sendJson(res, { error: 'Invalid credentials. Check your ID/Email and password.' }, 401);
            }
            if (user.status === 'Inactive') {
                return sendJson(res, { error: 'This account has been deactivated. Contact Super Admin.' }, 403);
            }

            // Strict Role Separation between Field Driver App (/driver/login) and Web Admin Portal (/login)
            const userIsDriver = isDriverRole(user.role);
            if (app_mode === 'driver' && !userIsDriver) {
                return sendJson(res, { error: 'Access denied. Only Field Driver accounts can sign in to the Driver App.' }, 403);
            }
            if (app_mode === 'admin' && userIsDriver) {
                return sendJson(res, { error: 'Field Driver accounts must sign in using the Field Driver App (/driver/login).' }, 403);
            }

            // Resolve initial workspace / project
            let selectedProjectId = Number(project_id || user.project_id || 1);
            const validProj = await db.get('SELECT id FROM projects WHERE id = ?', [selectedProjectId]);
            if (!validProj || !userCanAccessProject(user, selectedProjectId)) {
                const firstProj = await db.get('SELECT id FROM projects ORDER BY id ASC LIMIT 1');
                selectedProjectId = firstProj?.id || 1;
            }

            const token = crypto.randomBytes(32).toString('hex');
            const ttlMs = (remember ? 7 : 1) * 24 * 60 * 60 * 1000;
            const expiresAt = new Date(Date.now() + ttlMs).toISOString();
            const now = new Date().toISOString();

            await db.run(
                'INSERT INTO sessions (token, user_id, active_project_id, expires_at, created_at) VALUES (?, ?, ?, ?, ?)',
                [token, user.id, selectedProjectId, expiresAt, now]
            );
            await db.run('UPDATE users SET last_login_at = ?, last_seen_at = ? WHERE id = ?', [now, now, user.id]);

            const maxAge = Math.floor(ttlMs / 1000);
            const secAttr = cookieSecurityAttr(req);
            const cookiesOut = [
                `gke_session=${encodeURIComponent(token)}; HttpOnly; Path=/; SameSite=Lax; Max-Age=${maxAge}${secAttr}`,
                `gke_project_id=${selectedProjectId}; Path=/; SameSite=Lax; Max-Age=${maxAge}${secAttr}`
            ];
            const safe = sanitizeUser(user);
            const dest = userIsDriver ? '/driver/pwa' : '/dashboard';
            return sendJson(res, { user: safe, active_project_id: selectedProjectId, redirect: dest }, 200, { 'Set-Cookie': cookiesOut });
        } catch (err) {
            return sendJson(res, { error: err.message }, 400);
        }
    }

    if (pathname === '/api/v1/auth/logout' && method === 'POST') {
        const cookies = parseCookies(req);
        if (cookies.gke_session) {
            await db.run('DELETE FROM sessions WHERE token = ?', [cookies.gke_session]);
        }
        const secAttr = cookieSecurityAttr(req);
        return sendJson(res, { ok: true }, 200, { 'Set-Cookie': `gke_session=; HttpOnly; Path=/; SameSite=Lax; Max-Age=0${secAttr}` });
    }

    if (pathname === '/api/v1/auth/me' && method === 'GET') {
        if (!authUser) return sendJson(res, { authenticated: false }, 401);
        return sendJson(res, { authenticated: true, user: authUser });
    }

    // ---------------------------------------------------------------------
    // Login Pages (/login & Dedicated Mobile Driver App Login /driver/login)
    // ---------------------------------------------------------------------
    if (pathname === '/login') {
        if (authUser) {
            return redirect(res, isDriverRole(authUser.role) ? '/driver/pwa' : '/dashboard');
        }
        return sendHtml(res, renderView('auth/login.blade.php'));
    }

    if (pathname === '/driver/login') {
        if (authUser && isDriverRole(authUser.role)) {
            return redirect(res, '/driver/pwa');
        }
        return sendHtml(res, renderView('driver/login.blade.php'));
    }

    // ---------------------------------------------------------------------
    // Printable 2-Page Collage (/reports/pdf-collage/:id) — Auth & Active-Project Locked
    // Note: Exact /reports/pdf-collage opens the School-First Master List below
    // ---------------------------------------------------------------------
    if (pathname.startsWith('/reports/pdf-collage/') && pathname.split('/')[3]) {
        if (!authUser) {
            const nextUrl = encodeURIComponent(pathname + (url.search || ''));
            return redirect(res, `/login?next=${nextUrl}`);
        }
        if (isDriverRole(authUser.role)) {
            return redirect(res, '/driver/pwa');
        }
        const projectCtx = await resolveActiveProject(req, url, authUser);
        if (!hasPermission(authUser, 'export_reports')) {
            return sendForbiddenPage(res, authUser, projectCtx, 'export_reports', 'PDF Collage Reports');
        }
        const idPart = decodeURIComponent(pathname.split('/')[3] || '');
        const viewData = await buildCollageViewData(idPart, projectCtx.activeProject.id);
        if (!viewData) {
            return sendHtml(
                res,
                `<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="/images/cleangkelogo.png">
    <title>School ID Not Found - GKE Logistics Hub</title>
</head>
<body style="margin:0;padding:48px 16px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;background:#f1f5f9;color:#0f172a;">
    <div style="max-width:560px;margin:0 auto;background:#ffffff;border:1.5px solid #fca5a5;border-radius:16px;box-shadow:0 12px 30px rgba(15,23,42,0.10);overflow:hidden;">
        <div style="background:#fef2f2;border-bottom:1px solid #fecaca;padding:18px 24px;display:flex;align-items:center;justify-content:space-between;gap:12px;">
            <span style="display:inline-flex;align-items:center;gap:6px;padding:5px 11px;border-radius:9999px;background:#dc2626;color:#ffffff;font-size:11px;font-weight:800;letter-spacing:0.04em;text-transform:uppercase;">
                &#9888; School ID Not Found
            </span>
            <span style="padding:4px 10px;border-radius:8px;background:#eef2ff;border:1px solid #c7d2fe;color:#3730a3;font-size:11px;font-weight:800;text-transform:uppercase;">
                ${escHtml(projectCtx.activeProject.code)}
            </span>
        </div>
        <div style="padding:24px;">
            <h1 style="margin:0 0 10px;font-size:19px;font-weight:900;color:#7f1d1d;">
                School ID ${escHtml(idPart)} is not found in ${escHtml(projectCtx.activeProject.code)}
            </h1>
            <p style="margin:0 0 18px;color:#475569;font-size:14px;line-height:1.55;">
                No beneficiary school or delivery matching <code style="padding:2px 6px;border-radius:6px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;font-weight:700;">${escHtml(idPart)}</code> exists in the active contract workspace (<strong>${escHtml(projectCtx.activeProject.name)}</strong>).
            </p>
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;padding-top:4px;">
                <a href="/reports/pdf-collage" style="display:inline-flex;align-items:center;gap:6px;padding:10px 16px;border-radius:10px;background:#1e40af;color:#ffffff;font-size:13px;font-weight:800;text-decoration:none;box-shadow:0 2px 6px rgba(30,64,175,0.25);">
                    &larr; Return to 2-Page Collage Master List
                </a>
                <a href="/pod-audit" style="display:inline-flex;align-items:center;gap:6px;padding:10px 14px;border-radius:10px;background:#f1f5f9;border:1px solid #cbd5e1;color:#334155;font-size:13px;font-weight:700;text-decoration:none;">
                    Back to POD Audit
                </a>
            </div>
        </div>
    </div>
</body>
</html>`,
                404
            );
        }
        return sendHtml(res, renderView('reports/pdf-collage.blade.php', viewData, authUser, projectCtx));
    }

    // ---------------------------------------------------------------------
    // Operations Chat API (/api/chat/* — Channels, DMs, Presence Heartbeat, SSE)
    // ---------------------------------------------------------------------
    if (pathname.startsWith('/api/chat/')) {
        if (!authUser) {
            return sendJson(res, { error: 'Authentication required' }, 401);
        }

        const projectCtx = await resolveActiveProject(req, url, authUser);
        const activeProject = projectCtx.activeProject;
        const activeProjectId = Number(activeProject.id || 1);
        const userIsDriver = isDriverRole(authUser.role);

        // 1. Online Presence Heartbeat (20s client ping)
        if (pathname === '/api/chat/heartbeat' && method === 'POST') {
            const now = new Date().toISOString();
            await db.run('UPDATE users SET last_seen_at = ? WHERE id = ?', [now, authUser.id]);
            return sendJson(res, { ok: true, user_id: authUser.id, last_seen_at: now });
        }

        if (!requireApiPermission(res, authUser, 'view_messages')) return;

        // 2. Real-Time SSE Stream (/api/chat/stream)
        if (pathname === '/api/chat/stream' && method === 'GET') {
            res.writeHead(200, {
                'Content-Type': 'text/event-stream',
                'Cache-Control': 'no-cache, no-transform',
                Connection: 'keep-alive',
                'X-Accel-Buffering': 'no'
            });
            res.write(`event: connected\ndata: ${JSON.stringify({ ok: true, user_id: authUser.id, project_id: activeProjectId })}\n\n`);
            const clientObj = { res, userId: authUser.id, role: authUser.role, projectId: activeProjectId };
            chatSseClients.add(clientObj);
            const keepAlive = setInterval(() => {
                try { res.write(': keepalive\n\n'); } catch (_) {}
            }, 20000);
            req.on('close', () => {
                clearInterval(keepAlive);
                chatSseClients.delete(clientObj);
            });
            return;
        }

        // 3. Quick School & Shipment Reference Picker (/api/chat/references?q=...)
        if (pathname === '/api/chat/references' && method === 'GET') {
            const q = (url.searchParams.get('q') || '').trim();
            let schools = [];
            let shipments = [];
            if (q) {
                const like = `%${q}%`;
                schools = await db.query(
                    `SELECT id, school_id, school_name, region, division, municipality, delivery_status
                     FROM schools
                     WHERE project_id = ? AND (LOWER(school_id) LIKE LOWER(?) OR LOWER(school_name) LIKE LOWER(?) OR LOWER(municipality) LIKE LOWER(?))
                     ORDER BY id ASC LIMIT 8`,
                    [activeProjectId, like, like, like]
                );
                shipments = await db.query(
                    `SELECT id, tracking_number, batch_number, driver_name, vehicle_plate, region, status
                     FROM shipments
                     WHERE project_id = ? AND (LOWER(tracking_number) LIKE LOWER(?) OR LOWER(batch_number) LIKE LOWER(?) OR LOWER(driver_name) LIKE LOWER(?))
                     ORDER BY id DESC LIMIT 5`,
                    [activeProjectId, like, like, like]
                );
            } else {
                schools = await db.query(
                    `SELECT id, school_id, school_name, region, division, municipality, delivery_status
                     FROM schools WHERE project_id = ? ORDER BY pin_verified DESC, id ASC LIMIT 6`,
                    [activeProjectId]
                );
                shipments = await db.query(
                    `SELECT id, tracking_number, batch_number, driver_name, vehicle_plate, region, status
                     FROM shipments WHERE project_id = ? ORDER BY id DESC LIMIT 5`,
                    [activeProjectId]
                );
            }
            return sendJson(res, { schools, shipments, project: activeProject });
        }

        // 4. Bootstrap Channels, Presence & Unread Counts (/api/chat/channels or /api/chat/bootstrap)
        if ((pathname === '/api/chat/channels' || pathname === '/api/chat/bootstrap') && method === 'GET') {
            await db.ensureProjectChatChannels(activeProjectId);
            const now = new Date().toISOString();
            await db.run('UPDATE users SET last_seen_at = ? WHERE id = ?', [now, authUser.id]);

            // Fetch all active users for presence strip & DM directory
            const allUsersRaw = await db.query(
                `SELECT id, name, email, role, role_title, assigned_region, truck_plate, phone, status, last_seen_at, last_login_at
                 FROM users WHERE COALESCE(status, 'Active') != 'Inactive' ORDER BY id ASC`
            );
            const usersById = new Map();
            const enrichedUsers = allUsersRaw.map(u => {
                const online = isUserOnline(u.last_seen_at, u.id, authUser.id);
                const obj = {
                    ...u,
                    is_online: online,
                    role_badge: formatUserRoleBadge(u)
                };
                usersById.set(Number(u.id), obj);
                return obj;
            });

            // Fetch read cursors for authUser
            const readRows = await db.query('SELECT channel_id, last_read_message_id FROM chat_channel_reads WHERE user_id = ?', [authUser.id]);
            const readMap = new Map(readRows.map(r => [Number(r.channel_id), Number(r.last_read_message_id || 0)]));

            // Helper to enrich a channel with last message & unread count
            const enrichChannel = async (ch) => {
                const lastMsg = await db.get(
                    `SELECT m.id, m.sender_id, m.message, m.created_at, u.name as sender_name
                     FROM chat_messages m
                     LEFT JOIN users u ON u.id = m.sender_id
                     WHERE m.channel_id = ?
                     ORDER BY m.id DESC LIMIT 1`,
                    [ch.id]
                );
                const lastReadId = readMap.get(Number(ch.id)) || 0;
                const unreadRow = await db.get(
                    `SELECT COUNT(*) as c FROM chat_messages
                     WHERE channel_id = ? AND id > ? AND sender_id != ?`,
                    [ch.id, lastReadId, authUser.id]
                );
                return {
                    ...ch,
                    unread_count: Number(unreadRow?.c || 0),
                    last_message: lastMsg?.message || '',
                    last_message_at: lastMsg?.created_at || ch.created_at,
                    last_sender_name: lastMsg?.sender_name || ''
                };
            };

            // Determine driver's region & coordinator if driver
            let driverCoordinator = null;
            let driverRegionGc = null;
            let groupChannels = [];
            const isAllRegionsDriver = userIsDriver && (!authUser.assigned_region || authUser.assigned_region === 'All Regions');

            if (userIsDriver) {
                if (isAllRegionsDriver) {
                    // All-Regions drivers can access every Regional Team GC in the active project (never locked to CARAGA)
                    const rawRegGcs = await db.query(
                        "SELECT * FROM chat_channels WHERE project_id = ? AND type = 'region_gc' ORDER BY id ASC",
                        [activeProjectId]
                    );
                    const regOrder = sortRegionNames(rawRegGcs.map(c => c.region));
                    const regMap = new Map(rawRegGcs.map(c => [c.region, c]));
                    const orderedRegGcs = regOrder.map(r => regMap.get(r)).filter(Boolean);

                    for (const g of orderedRegGcs) {
                        const enriched = await enrichChannel(g);
                        const memberCount = enrichedUsers.filter(u => u.assigned_region === g.region || u.assigned_region === 'All Regions').length;
                        groupChannels.push({ ...enriched, member_count: memberCount });
                    }

                    // Prefer active stop/route region in the current project as default selection (not stale cross-project routes)
                    let preferredRegion = '';
                    const activeStopReg = await db.get(
                        `SELECT s.region
                         FROM route_stops rs
                         JOIN routes r ON r.id = rs.route_id
                         JOIN schools s ON s.id = rs.school_id
                         WHERE r.driver_id = ? AND s.project_id = ?
                           AND COALESCE(rs.status, 'Pending') NOT IN ('Done', 'Delivered', 'Completed')
                           AND s.region IS NOT NULL AND s.region != ''
                         ORDER BY r.id DESC, rs.stop_order ASC LIMIT 1`,
                        [authUser.id, activeProjectId]
                    );
                    if (activeStopReg?.region && activeStopReg.region !== 'All Regions') {
                        preferredRegion = String(activeStopReg.region).trim();
                    }
                    if (!preferredRegion) {
                        const projRoute = await db.get(
                            `SELECT region FROM routes
                             WHERE driver_id = ? AND project_id = ? AND region IS NOT NULL AND region != ''
                             ORDER BY id DESC LIMIT 1`,
                            [authUser.id, activeProjectId]
                        );
                        if (projRoute?.region && projRoute.region !== 'All Regions') {
                            preferredRegion = String(projRoute.region).trim();
                        }
                    }

                    driverRegionGc = (preferredRegion
                        ? groupChannels.find(c => String(c.region || '').toLowerCase() === preferredRegion.toLowerCase())
                        : null) || groupChannels[0] || null;

                    // All-Regions driver DM: prioritize All-Regions Coordinator or HQ Super Admin (not a single-region coordinator)
                    const coord = enrichedUsers.find(u => u.role === 'Region Coordinator' && (!u.assigned_region || u.assigned_region === 'All Regions'))
                        || enrichedUsers.find(u => u.role === 'Super Admin' && (String(u.email || '').includes('coord') || String(u.name || '').toLowerCase().includes('steph')))
                        || enrichedUsers.find(u => u.role === 'Super Admin')
                        || (preferredRegion ? enrichedUsers.find(u => u.role === 'Region Coordinator' && u.assigned_region === preferredRegion) : null)
                        || enrichedUsers.find(u => u.role === 'Region Coordinator');
                    if (coord) {
                        const dmCh = await findOrCreateDirectChannel(activeProjectId, authUser.id, coord.id);
                        const enrichedDm = await enrichChannel(dmCh);
                        driverCoordinator = {
                            ...coord,
                            channel_id: enrichedDm.id,
                            unread_count: enrichedDm.unread_count,
                            last_message: enrichedDm.last_message,
                            last_message_at: enrichedDm.last_message_at
                        };
                    }
                } else {
                    const driverRegion = String(authUser.assigned_region).trim();

                    // Ensure regional GC exists for this driver's assigned region
                    let regGc = await db.get(
                        "SELECT * FROM chat_channels WHERE project_id = ? AND type = 'region_gc' AND LOWER(region) = LOWER(?) LIMIT 1",
                        [activeProjectId, driverRegion]
                    );
                    if (!regGc) {
                        const ins = await db.run(
                            `INSERT INTO chat_channels (project_id, type, region, name, dm_key, created_at)
                             VALUES (?, 'region_gc', ?, ?, '', ?)`,
                            [activeProjectId, driverRegion, `# ${driverRegion} GC`, now]
                        );
                        regGc = await db.get('SELECT * FROM chat_channels WHERE id = ?', [ins.lastInsertRowid]);
                    }
                    driverRegionGc = await enrichChannel(regGc);
                    groupChannels = [driverRegionGc];

                    // Find assigned Region Coordinator (exact region -> All Regions coordinator -> Super Admin -> any Coordinator)
                    const coord = enrichedUsers.find(u => u.role === 'Region Coordinator' && u.assigned_region === driverRegion)
                        || enrichedUsers.find(u => u.role === 'Region Coordinator' && (!u.assigned_region || u.assigned_region === 'All Regions'))
                        || enrichedUsers.find(u => u.role === 'Super Admin' && (String(u.email || '').includes('coord') || String(u.name || '').toLowerCase().includes('steph')))
                        || enrichedUsers.find(u => u.role === 'Super Admin')
                        || enrichedUsers.find(u => u.role === 'Region Coordinator');
                    if (coord) {
                        const dmCh = await findOrCreateDirectChannel(activeProjectId, authUser.id, coord.id);
                        const enrichedDm = await enrichChannel(dmCh);
                        driverCoordinator = {
                            ...coord,
                            channel_id: enrichedDm.id,
                            unread_count: enrichedDm.unread_count,
                            last_message: enrichedDm.last_message,
                            last_message_at: enrichedDm.last_message_at
                        };
                    }
                }
            } else {
                // Admin / Coordinator / Warehouse Supervisor: "# All Coordinators & HQ" + all dynamic Regional GCs for active project
                const rawGroups = await db.query(
                    `SELECT * FROM chat_channels
                     WHERE project_id = ? AND type IN ('all_coordinators', 'region_gc')
                     ORDER BY CASE WHEN type = 'all_coordinators' THEN 0 ELSE 1 END, id ASC`,
                    [activeProjectId]
                );
                const hqChannels = rawGroups.filter(c => c.type === 'all_coordinators');
                const regOrder = sortRegionNames(rawGroups.filter(c => c.type === 'region_gc').map(c => c.region));
                const regMap = new Map(rawGroups.filter(c => c.type === 'region_gc').map(c => [c.region, c]));
                const orderedGroups = [...hqChannels, ...regOrder.map(r => regMap.get(r)).filter(Boolean)];

                for (const g of orderedGroups) {
                    const enriched = await enrichChannel(g);
                    // Count staff/drivers matching this region (or non-drivers for HQ)
                    const memberCount = g.type === 'all_coordinators'
                        ? enrichedUsers.filter(u => !isDriverRole(u.role)).length
                        : enrichedUsers.filter(u => u.assigned_region === g.region || u.assigned_region === 'All Regions').length;
                    groupChannels.push({ ...enriched, member_count: memberCount });
                }
            }

            // Direct Messages involving authUser
            const rawDms = await db.query("SELECT * FROM chat_channels WHERE type = 'direct' ORDER BY id DESC");
            const directChannels = [];
            for (const dm of rawDms) {
                const participants = getDmParticipants(dm.dm_key);
                if (!participants.includes(Number(authUser.id))) continue;
                const peerId = participants.find(id => id !== Number(authUser.id)) || Number(authUser.id);
                const peer = usersById.get(peerId);
                if (!peer) continue;
                const enriched = await enrichChannel(dm);
                directChannels.push({
                    ...enriched,
                    peer_id: peer.id,
                    peer_name: peer.name,
                    peer_role: peer.role,
                    peer_role_badge: peer.role_badge,
                    peer_region: peer.assigned_region,
                    peer_truck_plate: peer.truck_plate,
                    peer_online: peer.is_online,
                    display_name: peer.name
                });
            }
            directChannels.sort((a, b) => String(b.last_message_at || '').localeCompare(String(a.last_message_at || '')));

            const totalUnread = [...groupChannels, ...directChannels].reduce((sum, c) => sum + Number(c.unread_count || 0), 0);
            const priorityData = await fetchPriorityMessagesForUser(activeProjectId, authUser);
            const sortedPresence = [...enrichedUsers].sort((a, b) => {
                if (a.is_online !== b.is_online) return a.is_online ? -1 : 1;
                return a.name.localeCompare(b.name);
            });

            return sendJson(res, {
                me: { ...authUser, role_badge: formatUserRoleBadge(authUser), is_online: true },
                project: activeProject,
                is_all_regions: isAllRegionsDriver || (!userIsDriver && (!authUser.assigned_region || authUser.assigned_region === 'All Regions')),
                online_users: sortedPresence,
                group_channels: groupChannels,
                direct_channels: directChannels,
                driver_coordinator: driverCoordinator,
                driver_region_gc: driverRegionGc,
                total_unread: totalUnread,
                priority_messages: priorityData.items,
                priority_unread_count: priorityData.unreadCount
            });
        }

        // 5. Find or Create Direct Message Channel (/api/chat/direct)
        if (pathname === '/api/chat/direct' && method === 'POST') {
            const b = await readJsonBody(req);
            const peerId = Number(b.peer_user_id);
            if (!peerId || peerId === Number(authUser.id)) {
                return sendJson(res, { error: 'Valid peer_user_id is required.' }, 400);
            }
            const peer = await db.get('SELECT id, name, role, assigned_region, truck_plate, last_seen_at FROM users WHERE id = ?', [peerId]);
            if (!peer) return sendJson(res, { error: 'Recipient user not found.' }, 404);

            const ch = await findOrCreateDirectChannel(activeProjectId, authUser.id, peer.id);
            return sendJson(res, {
                ok: true,
                channel: {
                    ...ch,
                    peer_id: peer.id,
                    peer_name: peer.name,
                    peer_role: peer.role,
                    peer_role_badge: formatUserRoleBadge(peer),
                    peer_region: peer.assigned_region,
                    peer_truck_plate: peer.truck_plate,
                    peer_online: isUserOnline(peer.last_seen_at, peer.id, authUser.id),
                    display_name: peer.name
                }
            });
        }

        // 6. Channel Messages GET / POST & Read Cursor (/api/chat/channels/:id/messages|read)
        const chanReadMatch = pathname.match(/^\/api\/chat\/channels\/(\d+)\/read$/);
        if (chanReadMatch && method === 'POST') {
            const chanId = Number(chanReadMatch[1]);
            const ch = await db.get('SELECT * FROM chat_channels WHERE id = ?', [chanId]);
            if (!ch) return sendJson(res, { error: 'Channel not found.' }, 404);
            if (ch.type === 'all_coordinators' && userIsDriver) {
                return sendJson(res, { error: 'Access denied. HQ Coordinator channel is restricted to Admin/Coordinator staff.' }, 403);
            }
            if (ch.type !== 'direct' && !userCanAccessProject(authUser, ch.project_id)) {
                return sendJson(res, { error: 'Access denied for this project channel.' }, 403);
            }
            if (ch.type === 'direct') {
                const parts = getDmParticipants(ch.dm_key);
                if (parts.length > 0 && !parts.includes(Number(authUser.id)) && authUser.role !== 'Super Admin') {
                    return sendJson(res, { error: 'Access denied to this direct conversation.' }, 403);
                }
            }
            await markChannelRead(chanId, authUser.id);
            return sendJson(res, { ok: true });
        }

        const chanMsgMatch = pathname.match(/^\/api\/chat\/channels\/(\d+)\/messages$/);
        if (chanMsgMatch) {
            const chanId = Number(chanMsgMatch[1]);
            const ch = await db.get('SELECT * FROM chat_channels WHERE id = ?', [chanId]);
            if (!ch) return sendJson(res, { error: 'Channel not found.' }, 404);

            // Strict RBAC & Multi-Project Isolation on Chat Channels
            if (ch.type === 'all_coordinators' && userIsDriver) {
                return sendJson(res, { error: 'Access denied. # All Coordinators & HQ is restricted to Admins, Coordinators, and Warehouse Supervisors.' }, 403);
            }
            if (ch.type !== 'direct' && !userCanAccessProject(authUser, ch.project_id)) {
                return sendJson(res, { error: 'Access denied for this project channel.' }, 403);
            }
            if (ch.type !== 'direct' && !userIsDriver && Number(ch.project_id) !== Number(activeProjectId)) {
                return sendJson(res, { error: 'Channel does not belong to the active project workspace.' }, 403);
            }
            if (ch.type === 'direct') {
                const parts = getDmParticipants(ch.dm_key);
                if (parts.length > 0 && !parts.includes(Number(authUser.id)) && authUser.role !== 'Super Admin') {
                    return sendJson(res, { error: 'Access denied to this direct conversation.' }, 403);
                }
            }

            if (method === 'GET') {
                const afterId = Number(url.searchParams.get('after_id') || 0);
                const peek = url.searchParams.get('peek') === '1';
                const limit = Math.min(200, Math.max(1, Number(url.searchParams.get('limit') || 100)));

                const rows = afterId > 0
                    ? await db.query(
                        `SELECT m.*, u.name as sender_name, u.role as sender_role, u.role_title as sender_role_title, u.assigned_region as sender_region, u.truck_plate as sender_truck_plate
                         FROM chat_messages m
                         LEFT JOIN users u ON u.id = m.sender_id
                         WHERE m.channel_id = ? AND m.id > ?
                         ORDER BY m.id ASC LIMIT ?`,
                        [chanId, afterId, limit]
                    )
                    : await db.query(
                        `SELECT * FROM (
                            SELECT m.*, u.name as sender_name, u.role as sender_role, u.role_title as sender_role_title, u.assigned_region as sender_region, u.truck_plate as sender_truck_plate
                            FROM chat_messages m
                            LEFT JOIN users u ON u.id = m.sender_id
                            WHERE m.channel_id = ?
                            ORDER BY m.id DESC LIMIT ?
                         ) sub ORDER BY id ASC`,
                        [chanId, limit]
                    );

                const messages = rows.map(m => ({
                    ...m,
                    sender_name: m.sender_name || 'GKE User',
                    sender_role: m.sender_role || 'Staff',
                    role_badge: formatUserRoleBadge({
                        role: m.sender_role,
                        role_title: m.sender_role_title,
                        assigned_region: m.sender_region,
                        truck_plate: m.sender_truck_plate
                    })
                }));

                if (!peek) {
                    await markChannelRead(chanId, authUser.id);
                }
                return sendJson(res, { channel: ch, messages });
            }

            if (method === 'POST') {
                const b = await readJsonBody(req);
                const text = String(b.message || '').trim();
                const attachmentUrl = String(b.attachment_url || '').trim();
                if (!text && !attachmentUrl) {
                    return sendJson(res, { error: 'Message text or attachment is required.' }, 400);
                }

                let recipientId = b.recipient_id ? Number(b.recipient_id) : null;
                let participantIds = [];
                if (ch.type === 'direct') {
                    participantIds = getDmParticipants(ch.dm_key);
                    if (!recipientId) {
                        recipientId = participantIds.find(id => id !== Number(authUser.id)) || null;
                    }
                }

                const now = new Date().toISOString();
                const ins = await db.run(
                    `INSERT INTO chat_messages (channel_id, sender_id, recipient_id, message, attachment_url, is_read, created_at)
                     VALUES (?, ?, ?, ?, ?, 0, ?)`,
                    [chanId, authUser.id, recipientId, text || '[Attachment]', attachmentUrl, now]
                );
                await db.run('UPDATE users SET last_seen_at = ? WHERE id = ?', [now, authUser.id]);
                await markChannelRead(chanId, authUser.id);

                const enrichedMsg = {
                    id: ins.lastInsertRowid,
                    channel_id: chanId,
                    sender_id: authUser.id,
                    recipient_id: recipientId,
                    message: text || '[Attachment]',
                    attachment_url: attachmentUrl,
                    is_read: 0,
                    created_at: now,
                    sender_name: authUser.name,
                    sender_role: authUser.role,
                    sender_region: authUser.assigned_region,
                    sender_truck_plate: authUser.truck_plate,
                    role_badge: formatUserRoleBadge(authUser)
                };

                broadcastChatEvent('message', {
                    channel_id: chanId,
                    channel_type: ch.type,
                    project_id: ch.project_id,
                    participant_ids: participantIds,
                    message: enrichedMsg
                });

                return sendJson(res, { ok: true, message: enrichedMsg }, 201);
            }
        }

        return sendJson(res, { error: 'Chat API route not found' }, 404);
    }

    // ---------------------------------------------------------------------
    // Protected API Endpoints (Require Auth)
    // ---------------------------------------------------------------------
    if (pathname.startsWith('/api/v1/')) {
        if (!authUser) {
            return sendJson(res, { error: 'Authentication required' }, 401);
        }
        const rl = checkApiRateLimit(req);
        if (!rl.allowed) {
            return sendJson(res, { error: 'Too many requests. Please slow down and try again shortly.' }, 429, {
                'Retry-After': String(Math.ceil(rl.resetMs / 1000)),
                'X-RateLimit-Remaining': '0'
            });
        }

        const projectCtx = await resolveActiveProject(req, url, authUser);
        const activeProject = projectCtx.activeProject;
        const activeProjectId = Number(activeProject.id || 1);

        // Helper: enforce Region Coordinator scope
        const getEffectiveRegion = (requestedRegion) => {
            if (authUser.role === 'Region Coordinator' && authUser.assigned_region && authUser.assigned_region !== 'All Regions') {
                return authUser.assigned_region;
            }
            return requestedRegion || 'All Regions';
        };

        // Helper: map every school_id in the active project to its currently assigned driver (based on each driver's latest active route)
        const getActiveSchoolAssignmentsMap = async (projectId = activeProjectId) => {
            const rows = await db.query(
                `SELECT rs.school_id, rs.status as stop_status, r.id as route_id, r.driver_id,
                        u.name as driver_name, u.truck_plate
                 FROM route_stops rs
                 JOIN routes r ON r.id = rs.route_id
                 JOIN schools s ON s.id = rs.school_id
                 JOIN users u ON u.id = r.driver_id AND u.role = 'Field Driver' AND COALESCE(u.status, 'Active') != 'Inactive'
                 WHERE s.project_id = ?
                   AND r.id = COALESCE(
                       (SELECT MAX(r2.id) FROM routes r2 WHERE r2.driver_id = u.id AND r2.project_id = ?),
                       (SELECT MAX(r3.id) FROM routes r3 WHERE r3.driver_id = u.id)
                   )
                 ORDER BY r.id DESC`,
                [Number(projectId), Number(projectId)]
            );
            const assignedMap = new Map();
            for (const row of rows) {
                const sid = Number(row.school_id);
                if (!assignedMap.has(sid)) {
                    assignedMap.set(sid, {
                        driver_id: Number(row.driver_id),
                        driver_name: row.driver_name || 'Assigned Driver',
                        truck_plate: row.truck_plate || '',
                        route_id: Number(row.route_id),
                        stop_status: row.stop_status || 'Pending'
                    });
                }
            }
            return assignedMap;
        };

        // 0A. Multi-Project Workspace Management APIs
        if (pathname === '/api/v1/projects' && method === 'GET') {
            return sendJson(res, {
                projects: projectCtx.projects,
                active_project_id: activeProjectId,
                active_project: activeProject
            });
        }

        if (pathname === '/api/v1/projects' && method === 'POST') {
            if (!requireApiPermission(res, authUser, ['manage_users', 'manage_routes'])) return;
            try {
                const b = await readJsonBody(req);
                const name = String(b.name || '').trim();
                if (!name) return sendJson(res, { error: 'Project / Contract Name is required.' }, 400);

                let code = generateProjectCode(name, b.code);
                const dup = await db.get('SELECT id FROM projects WHERE UPPER(code) = UPPER(?)', [code]);
                if (dup) {
                    code = `${code.slice(0, 8)}${Math.floor(10 + Math.random() * 89)}`;
                }

                const now = new Date().toISOString();
                const quotationDate = formatDateOnly(b.quotation_date);
                const transactionDate = formatDateOnly(b.transaction_date);
                const targetCompletionDate = formatDateOnly(b.target_completion_date);
                const ins = await db.run(
                    `INSERT INTO projects (code, name, client_name, contract_no, cargo_type, description, quotation_date, transaction_date, target_completion_date, status, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                    [
                        code,
                        name,
                        String(b.client_name || 'Department of Education (DepEd)').trim(),
                        String(b.contract_no || '').trim(),
                        String(b.cargo_type || 'Educational Equipment').trim(),
                        String(b.description || '').trim(),
                        quotationDate,
                        transactionDate,
                        targetCompletionDate,
                        String(b.status || 'Active').trim(),
                        now
                    ]
                );
                const newId = ins.lastInsertRowid;
                await db.ensureProjectChatChannels(newId);
                const created = await db.get('SELECT * FROM projects WHERE id = ?', [newId]);

                const extraHeaders = {};
                if (b.activate !== false) {
                    if (authUser.session_token) {
                        await db.run('UPDATE sessions SET active_project_id = ? WHERE token = ?', [newId, authUser.session_token]);
                    }
                    extraHeaders['Set-Cookie'] = `gke_project_id=${newId}; Path=/; SameSite=Lax; Max-Age=604800${cookieSecurityAttr(req)}`;
                }

                return sendJson(res, {
                    ok: true,
                    project: {
                        ...created,
                        quotation_date: formatDateOnly(created?.quotation_date),
                        transaction_date: formatDateOnly(created?.transaction_date),
                        target_completion_date: formatDateOnly(created?.target_completion_date),
                        lot_schema: parseJsonSafe(created?.lot_schema, []),
                        regions_json: parseJsonSafe(created?.regions_json, []),
                        school_count: 0,
                        region_count: 0,
                        done_count: 0
                    }
                }, 201, extraHeaders);
            } catch (err) {
                return sendJson(res, { error: err.message }, 400);
            }
        }

        const projectUpdateMatch = pathname.match(/^\/api\/v1\/projects\/(\d+)$/);
        if (projectUpdateMatch && (method === 'PATCH' || method === 'PUT')) {
            if (!requireApiPermission(res, authUser, ['manage_users', 'manage_routes', 'manage_shipments'])) return;
            const projId = Number(projectUpdateMatch[1]);
            if (!userCanAccessProject(authUser, projId)) {
                return sendJson(res, { error: 'Access denied for this contract workspace.' }, 403);
            }
            const existingProj = await db.get('SELECT * FROM projects WHERE id = ?', [projId]);
            if (!existingProj) return sendJson(res, { error: 'Project / Contract not found.' }, 404);
            try {
                const b = await readJsonBody(req);
                const hasField = (k) => Object.prototype.hasOwnProperty.call(b, k);
                const nextName = hasField('name') && String(b.name || '').trim() ? String(b.name).trim() : existingProj.name;
                const nextClient = hasField('client_name') ? String(b.client_name || '').trim() : existingProj.client_name;
                const nextContract = hasField('contract_no') ? String(b.contract_no || '').trim() : existingProj.contract_no;
                const nextCargo = hasField('cargo_type') ? String(b.cargo_type || '').trim() : existingProj.cargo_type;
                const nextDesc = hasField('description') ? String(b.description || '').trim() : existingProj.description;
                const nextQuotationDate = hasField('quotation_date') ? formatDateOnly(b.quotation_date) : formatDateOnly(existingProj.quotation_date);
                const nextTransactionDate = hasField('transaction_date') ? formatDateOnly(b.transaction_date) : formatDateOnly(existingProj.transaction_date);
                const nextTargetCompletionDate = hasField('target_completion_date') ? formatDateOnly(b.target_completion_date) : formatDateOnly(existingProj.target_completion_date);

                await db.run(
                    `UPDATE projects
                     SET name = ?, client_name = ?, contract_no = ?, cargo_type = ?, description = ?,
                         quotation_date = ?, transaction_date = ?, target_completion_date = ?
                     WHERE id = ?`,
                    [nextName, nextClient, nextContract, nextCargo, nextDesc, nextQuotationDate, nextTransactionDate, nextTargetCompletionDate, projId]
                );
                const refreshed = (await getProjectsWithStats(authUser)).find(p => Number(p.id) === projId)
                    || await db.get('SELECT * FROM projects WHERE id = ?', [projId]);
                return sendJson(res, {
                    ok: true,
                    project: refreshed ? {
                        ...refreshed,
                        quotation_date: formatDateOnly(refreshed.quotation_date),
                        transaction_date: formatDateOnly(refreshed.transaction_date),
                        target_completion_date: formatDateOnly(refreshed.target_completion_date)
                    } : null
                });
            } catch (err) {
                return sendJson(res, { error: err?.message || 'Failed to update contract details.' }, 400);
            }
        }

        if (pathname === '/api/v1/projects/switch' && method === 'POST') {
            const b = await readJsonBody(req);
            const targetId = Number(b.project_id);
            const target = projectCtx.projects.find(p => Number(p.id) === targetId);
            if (!target) return sendJson(res, { error: 'Project workspace not found or access denied.' }, 404);
            if (authUser.session_token) {
                await db.run('UPDATE sessions SET active_project_id = ? WHERE token = ?', [targetId, authUser.session_token]);
            }
            return sendJson(
                res,
                { ok: true, active_project_id: targetId, active_project: target },
                200,
                { 'Set-Cookie': `gke_project_id=${targetId}; Path=/; SameSite=Lax; Max-Age=604800${cookieSecurityAttr(req)}` }
            );
        }

        // 0B. Dynamic Regions & Divisions for Active Project (NO hardcoded regions)
        if (pathname === '/api/v1/regions' && method === 'GET') {
            const rows = await db.query(
                `SELECT DISTINCT region, division
                 FROM schools
                 WHERE project_id = ? AND region IS NOT NULL AND region != ''
                 ORDER BY region ASC, division ASC`,
                [activeProjectId]
            );
            const regions = sortRegionNames(rows.map(r => r.region));
            const divisionsByRegion = {};
            const allDivisions = new Set();
            for (const r of rows) {
                if (!divisionsByRegion[r.region]) divisionsByRegion[r.region] = [];
                if (r.division) {
                    divisionsByRegion[r.region].push(r.division);
                    allDivisions.add(r.division);
                }
            }
            const allSchoolRegRows = await db.query(
                `SELECT DISTINCT region FROM schools WHERE region IS NOT NULL AND region != ''`
            );
            const allUserRegRows = await db.query(
                `SELECT DISTINCT assigned_region FROM users WHERE assigned_region IS NOT NULL AND assigned_region != '' AND assigned_region != 'All Regions'`
            );
            const allProjectRegions = sortRegionNames([
                ...allSchoolRegRows.map(r => r.region),
                ...allUserRegRows.map(r => r.assigned_region)
            ]);

            return sendJson(res, {
                project_id: activeProjectId,
                project: activeProject,
                regions,
                all_project_regions: allProjectRegions,
                divisions: [...allDivisions].sort(),
                divisions_by_region: divisionsByRegion
            });
        }

        // 0C. Live Duplicate DepEd School ID Lookup + Cross-Contract Contact Prefill (Scoped to Active Project)
        if (pathname === '/api/v1/schools/check-id' && method === 'GET') {
            const sid = String(url.searchParams.get('school_id') || '').trim();
            if (!/^\d{6}$/.test(sid)) {
                return sendJson(res, {
                    school_id: sid,
                    project_id: activeProjectId,
                    project_code: activeProject.code,
                    project_name: activeProject.name,
                    valid_format: false,
                    exists: false,
                    school: null,
                    cross_contract_contact: null
                });
            }
            const existing = await db.get(
                `SELECT id, school_id, school_name, region, division, municipality, contact_person, contact_number, received_by, received_contact
                 FROM schools
                 WHERE project_id = ? AND school_id = ?
                 LIMIT 1`,
                [activeProjectId, sid]
            );
            let crossContractContact = null;
            if (!existing) {
                const otherRow = await db.get(
                    `SELECT s.school_id, s.school_name, s.region, s.division, s.municipality, s.barangay, s.complete_address,
                            s.latitude, s.longitude, s.pin_verified,
                            s.contact_person, s.contact_number, s.received_by, s.received_contact,
                            p.code as project_code, p.name as project_name
                     FROM schools s
                     LEFT JOIN projects p ON p.id = s.project_id
                     WHERE s.school_id = ? AND s.project_id != ?
                       AND (COALESCE(s.contact_person, '') != '' OR COALESCE(s.contact_number, '') != ''
                            OR COALESCE(s.received_by, '') != '' OR COALESCE(s.received_contact, '') != '')
                     ORDER BY s.id DESC
                     LIMIT 1`,
                    [sid, activeProjectId]
                );
                if (otherRow) {
                    crossContractContact = {
                        school_id: otherRow.school_id,
                        school_name: otherRow.school_name || '',
                        contact_person: String(otherRow.contact_person || otherRow.received_by || '').trim(),
                        contact_number: String(otherRow.contact_number || otherRow.received_contact || '').trim(),
                        project_code: otherRow.project_code || '',
                        project_name: otherRow.project_name || ''
                    };
                }
            }
            return sendJson(res, {
                school_id: sid,
                project_id: activeProjectId,
                project_code: activeProject.code,
                project_name: activeProject.name,
                valid_format: true,
                exists: Boolean(existing),
                school: existing || null,
                cross_contract_contact: crossContractContact
            });
        }

        // 1. Multi-Region & Division Dashboard Analytics (100% Dynamic Regions scoped by project_id)
        if (pathname === '/api/v1/dashboard/analytics' && method === 'GET') {
            if (!requireApiPermission(res, authUser, 'view_dashboard')) return;
            const rawRegParam = url.searchParams.get('region');
            let reqReg = getEffectiveRegion(rawRegParam);

            // Dynamically query all distinct regions present in this project
            const distRows = await db.query(
                `SELECT DISTINCT region, division
                 FROM schools
                 WHERE project_id = ? AND region IS NOT NULL AND region != ''`,
                [activeProjectId]
            );
            const projectRegions = sortRegionNames(distRows.map(r => r.region));

            // If Region Coordinator's locked region doesn't exist in this project, still respect filter safely
            const filterBySingleRegion = Boolean(reqReg && reqReg !== 'All Regions' && reqReg !== 'NATIONWIDE' && projectRegions.includes(reqReg));
            if (reqReg && reqReg !== 'All Regions' && reqReg !== 'NATIONWIDE' && !projectRegions.includes(reqReg) && authUser.role !== 'Region Coordinator') {
                reqReg = 'All Regions';
            }

            const regAggRows = await db.query(
                `SELECT region,
                    COUNT(*) as total,
                    SUM(CASE WHEN delivery_status IN ('Done','Delivered','Completed') THEN 1 ELSE 0 END) as done,
                    SUM(CASE WHEN delivery_status NOT IN ('Done','Delivered','Completed') THEN 1 ELSE 0 END) as pending,
                    COUNT(DISTINCT division) as divisions,
                    SUM(total_cartons) as cartons
                 FROM schools
                 WHERE project_id = ? AND region IS NOT NULL AND region != ''
                 GROUP BY region`,
                [activeProjectId]
            );
            const regAggMap = new Map(regAggRows.map(r => [r.region, r]));
            const regionalCards = projectRegions.map(reg => {
                const agg = regAggMap.get(reg);
                const total = Number(agg?.total || 0);
                const done = Number(agg?.done || 0);
                const pending = Number(agg?.pending || 0);
                return {
                    region: reg,
                    total,
                    done,
                    pending,
                    divisions: Number(agg?.divisions || 0),
                    cartons: Number(agg?.cartons || 0),
                    pct: total > 0 ? Math.round((done / total) * 10000) / 100 : 0
                };
            });

            const whereClause = filterBySingleRegion ? 'WHERE project_id = ? AND region = ?' : 'WHERE project_id = ?';
            const whereParams = filterBySingleRegion ? [activeProjectId, reqReg] : [activeProjectId];

            const divRows = await db.query(
                `SELECT region, division,
                    COUNT(*) as total,
                    SUM(CASE WHEN delivery_status IN ('Done','Delivered','Completed') THEN 1 ELSE 0 END) as done,
                    SUM(CASE WHEN delivery_status NOT IN ('Done','Delivered','Completed') THEN 1 ELSE 0 END) as pending,
                    SUM(total_cartons) as cartons
                 FROM schools ${whereClause}
                 GROUP BY region, division
                 ORDER BY done DESC, total DESC`,
                whereParams
            );

            const divisions = divRows.map(d => {
                const total = Number(d.total || 0);
                const done = Number(d.done || 0);
                return {
                    region: d.region,
                    division: d.division,
                    total,
                    done,
                    pending: Number(d.pending || 0),
                    cartons: Number(d.cartons || 0),
                    pct: total > 0 ? Math.round((done / total) * 10000) / 100 : 0
                };
            });

            const lotRow = await db.get(
                `SELECT
                    COUNT(*) as total,
                    SUM(CASE WHEN delivery_status IN ('Done','Delivered','Completed') THEN 1 ELSE 0 END) as done,
                    SUM(CASE WHEN delivery_status NOT IN ('Done','Delivered','Completed') THEN 1 ELSE 0 END) as pending,
                    SUM(total_cartons) as cartons,
                    SUM(lot2_carton) as l2_ctns, SUM(lot2_cbm) as l2_cbm, SUM(lot2_gross_wt) as l2_wt,
                    SUM(lot9_carton) as l9_ctns, SUM(lot9_cbm) as l9_cbm, SUM(lot9_gross_wt) as l9_wt,
                    SUM(lot11_carton) as l11_ctns, SUM(lot11_cbm) as l11_cbm, SUM(lot11_gross_wt) as l11_wt
                 FROM schools ${whereClause}`,
                whereParams
            );

            // Compute completely dynamic per-project lot breakdown from projects.lot_schema + schools.lot_allocations
            const SME_LOT_LABELS = {
                'LOT 2': 'Science and Mathematics Equipment',
                'LOT 9': 'Mathematical Tools and Instrument',
                'LOT 11': 'Human Anatomy Models'
            };
            const isSmeWorkspace = String(activeProject.code || '').toUpperCase() === 'SME2';
            const schemaDefs = Array.isArray(activeProject.lot_schema)
                ? activeProject.lot_schema
                : parseJsonSafe(activeProject.lot_schema, []);
            const lotMetaMap = new Map();
            const dynamicAgg = new Map();
            for (const def of schemaDefs) {
                if (!def?.key) continue;
                const k = normalizeLotKey(def.key);
                if (isSmeWorkspace && k === 'LOT 7') continue;
                const desc = (isSmeWorkspace && SME_LOT_LABELS[k])
                    || def.description
                    || `${activeProject.cargo_type || 'Contract'} Cargo`;
                lotMetaMap.set(k, { key: k, label: def.label || k, description: desc });
                dynamicAgg.set(k, { cartons: 0, schools_count: 0, cbm: 0, gross_wt: 0 });
            }

            const allocRows = await db.query(
                `SELECT lot_allocations FROM schools ${whereClause} AND lot_allocations IS NOT NULL AND lot_allocations != '' AND lot_allocations != '{}'`,
                whereParams
            );
            for (const row of allocRows) {
                const alloc = parseJsonSafe(row.lot_allocations, {});
                for (const [rawK, rawV] of Object.entries(alloc || {})) {
                    const k = normalizeLotKey(rawK);
                    const qty = Number(rawV || 0);
                    if (!k || qty <= 0) continue;
                    if (isSmeWorkspace && k === 'LOT 7') continue;
                    if (!lotMetaMap.has(k)) {
                        lotMetaMap.set(k, {
                            key: k,
                            label: k,
                            description: (isSmeWorkspace && SME_LOT_LABELS[k]) || `${activeProject.cargo_type || 'Contract'} Cargo`
                        });
                    }
                    if (!dynamicAgg.has(k)) {
                        dynamicAgg.set(k, { cartons: 0, schools_count: 0, cbm: 0, gross_wt: 0 });
                    }
                    const b = dynamicAgg.get(k);
                    b.cartons += qty;
                    b.schools_count += 1;
                }
            }

            // Attach CBM & Gross Wt metrics for lots that have them (e.g., SME 2 Lots 2, 9, 11)
            if (dynamicAgg.has('LOT 2')) {
                dynamicAgg.get('LOT 2').cbm = Number(lotRow?.l2_cbm || 0);
                dynamicAgg.get('LOT 2').gross_wt = Number(lotRow?.l2_wt || 0);
            }
            if (dynamicAgg.has('LOT 9')) {
                dynamicAgg.get('LOT 9').cbm = Number(lotRow?.l9_cbm || 0);
                dynamicAgg.get('LOT 9').gross_wt = Number(lotRow?.l9_wt || 0);
            }
            if (dynamicAgg.has('LOT 11')) {
                dynamicAgg.get('LOT 11').cbm = Number(lotRow?.l11_cbm || 0);
                dynamicAgg.get('LOT 11').gross_wt = Number(lotRow?.l11_wt || 0);
            }

            // Show ONLY active/relevant lots with positive allocations in the current workspace/region filter
            const orderedLotKeys = sortLotKeys(
                Array.from(dynamicAgg.keys()).filter(k => {
                    const b = dynamicAgg.get(k);
                    return b && (b.cartons > 0 || b.schools_count > 0);
                })
            );
            const dynamicLots = orderedLotKeys.map(k => {
                const meta = lotMetaMap.get(k) || { key: k, label: k, description: '' };
                const b = dynamicAgg.get(k) || { cartons: 0, schools_count: 0, cbm: 0, gross_wt: 0 };
                const cartonsRounded = Math.round(b.cartons);
                const avgPerSchool = b.schools_count > 0 ? Number((cartonsRounded / b.schools_count).toFixed(1)) : 0;
                return {
                    key: k,
                    label: meta.label,
                    description: (isSmeWorkspace && SME_LOT_LABELS[k]) || meta.description,
                    cartons: cartonsRounded,
                    schools_count: b.schools_count,
                    avg_per_school: avgPerSchool,
                    cbm: Number(b.cbm.toFixed(2)),
                    gross_wt: Number(b.gross_wt.toFixed(2))
                };
            });

            const nw = await db.get('SELECT COUNT(*) as c FROM schools WHERE project_id = ?', [activeProjectId]);
            const podCnt = await db.get(
                `SELECT COUNT(*) as c FROM pod_photos p
                 LEFT JOIN deliveries d ON d.id = p.delivery_id
                 LEFT JOIN schools s ON s.id = d.school_id
                 WHERE COALESCE(s.project_id, p.project_id, 1) = ?`,
                [activeProjectId]
            );
            const chkCnt = await db.get('SELECT COUNT(*) as c FROM item_checklists WHERE project_id = ?', [activeProjectId]);
            const latestDel = await db.get(
                `SELECT d.id FROM deliveries d
                 JOIN schools s ON s.id = d.school_id
                 WHERE s.project_id = ?
                 ORDER BY CASE WHEN EXISTS (SELECT 1 FROM pod_photos p WHERE p.delivery_id = d.id) THEN 0 ELSE 1 END, d.id DESC
                 LIMIT 1`,
                [activeProjectId]
            );
            const firstProjSchool = !latestDel
                ? await db.get('SELECT school_id FROM schools WHERE project_id = ? ORDER BY id ASC LIMIT 1', [activeProjectId])
                : null;
            const latestCollageTarget = latestDel?.id ? String(latestDel.id) : (firstProjSchool?.school_id ? String(firstProjSchool.school_id) : null);

            const actTotal = Number(lotRow?.total || 0);
            const actDone = Number(lotRow?.done || 0);

            // Recent Field / Weather Delay Advisories across ALL regions of active contract (always visible regardless of region filter)
            const delayConds = ['fd.project_id = ?', "COALESCE(fd.status, 'Active') != 'Resolved'"];
            const delayParams = [activeProjectId];
            const activeDelays = await db.query(
                `SELECT fd.*, s.school_id as school_dep_id, s.school_name, s.region as school_region, s.division, s.municipality,
                        u.name as driver_name, u.truck_plate,
                        bu.name as backup_driver_name, bu.truck_plate as backup_driver_plate,
                        sh.tracking_number, sh.region as shipment_region
                 FROM field_delays fd
                 LEFT JOIN schools s ON s.id = fd.school_id
                 LEFT JOIN users u ON u.id = fd.driver_id
                 LEFT JOIN users bu ON bu.id = fd.backup_driver_id
                 LEFT JOIN shipments sh ON sh.id = fd.shipment_id
                 WHERE ${delayConds.join(' AND ')}
                 ORDER BY fd.reported_at DESC, fd.id DESC
                 LIMIT 20`,
                delayParams
            );
            const [priorityData, driverWorkload] = await Promise.all([
                fetchPriorityMessagesForUser(activeProjectId, authUser),
                getDriverWorkloadSummary(activeProjectId, filterBySingleRegion ? reqReg : null)
            ]);

            return sendJson(res, {
                project: activeProject,
                regions: projectRegions,
                selectedRegion: reqReg,
                summary: {
                    nationwideTotal: Number(nw?.c || 0),
                    regionCount: projectRegions.length,
                    podPhotoCount: Number(podCnt?.c || 0),
                    checklistCount: Number(chkCnt?.c || 0),
                    activeDelayCount: activeDelays.length,
                    priorityUnreadCount: priorityData.unreadCount,
                    latestCollageTarget
                },
                priorityMessages: priorityData.items,
                priorityUnreadCount: priorityData.unreadCount,
                driverWorkload: driverWorkload.drivers,
                driverWorkloadCounts: driverWorkload.counts,
                activeDelays: activeDelays.map(d => ({
                    ...d,
                    resolution_status: normalizeResolutionStatus(d.resolution_status, d.status === 'Resolved' ? 'Resolved' : 'Open'),
                    backup_driver_id: d.backup_driver_id ? Number(d.backup_driver_id) : null,
                    backup_driver_name: d.backup_driver_name || '',
                    backup_driver_plate: d.backup_driver_plate || '',
                    resolution_note: d.resolution_note || d.resolution_notes || '',
                    school_code: d.school_code || d.school_dep_id || '',
                    region: d.school_region || d.shipment_region || '',
                    icon: getDelayCategoryIcon(d.category)
                })),
                activeTotals: {
                    total: actTotal,
                    done: actDone,
                    pending: Number(lotRow?.pending || 0),
                    cartons: Number(lotRow?.cartons || 0),
                    pct: actTotal > 0 ? Math.round((actDone / actTotal) * 10000) / 100 : 0
                },
                regionalCards,
                divisions,
                dynamicLots,
                lots: {
                    lot2: { cartons: Number(lotRow?.l2_ctns || 0), cbm: Number(lotRow?.l2_cbm || 0), gross_wt: Number(lotRow?.l2_wt || 0) },
                    lot9: { cartons: Number(lotRow?.l9_ctns || 0), cbm: Number(lotRow?.l9_cbm || 0), gross_wt: Number(lotRow?.l9_wt || 0) },
                    lot11: { cartons: Number(lotRow?.l11_ctns || 0), cbm: Number(lotRow?.l11_cbm || 0), gross_wt: Number(lotRow?.l11_wt || 0) }
                }
            });
        }

        // 2. Item Checklists (Scoped to Active Project)
        if (pathname === '/api/v1/item-checklists' && method === 'GET') {
            if (!requireApiPermission(res, authUser, ['view_dashboard', 'manage_routes', 'manage_shipments'])) return;
            const items = await db.query(
                'SELECT * FROM item_checklists WHERE project_id = ? ORDER BY lot_no, source_sheet, id',
                [activeProjectId]
            );
            return sendJson(res, { items, project_id: activeProjectId });
        }

        // 3. Schools Search / List (Scoped to Active Project + Dynamic Regions & Divisions)
        if (pathname === '/api/v1/schools' && method === 'GET') {
            if (!requireApiPermission(res, authUser, ['view_dashboard', 'manage_routes', 'manage_shipments', 'view_pod_audit', 'export_reports'])) return;
            const q = (url.searchParams.get('q') || '').trim();
            const rawReg = url.searchParams.get('region') || 'All Regions';
            const division = (url.searchParams.get('division') || '').trim();
            const status = (url.searchParams.get('status') || '').trim();
            const authFilter = (url.searchParams.get('auth_filter') || '').trim();
            const hasPhotos = url.searchParams.get('has_photos') === '1';
            const unassignedOnly = url.searchParams.get('unassigned_only') === '1';
            const sortMode = (url.searchParams.get('sort') || '').trim();
            const page = Math.max(1, Number(url.searchParams.get('page') || 1));
            const limit = Math.min(200, Math.max(1, Number(url.searchParams.get('limit') || 30)));
            const offset = (page - 1) * limit;

            const activeAssignmentsMap = await getActiveSchoolAssignmentsMap(activeProjectId);

            const conditions = ['project_id = ?'];
            const params = [activeProjectId];

            if (unassignedOnly && activeAssignmentsMap.size > 0) {
                const assignedIds = [...activeAssignmentsMap.keys()];
                const ph = assignedIds.map(() => '?').join(',');
                conditions.push(`id NOT IN (${ph})`);
                params.push(...assignedIds);
            }

            const effectiveReg = authUser.role === 'Region Coordinator' && authUser.assigned_region && authUser.assigned_region !== 'All Regions'
                ? authUser.assigned_region
                : rawReg;

            if (effectiveReg && effectiveReg !== 'All Regions' && effectiveReg !== 'NATIONWIDE') {
                conditions.push('region = ?');
                params.push(effectiveReg);
            }

            if (division) {
                conditions.push('division = ?');
                params.push(division);
            }
            if (status) {
                if (status === 'Done') {
                    conditions.push("delivery_status IN ('Done','Delivered','Completed')");
                } else if (status === 'HasPhotos') {
                    conditions.push('EXISTS (SELECT 1 FROM deliveries d JOIN pod_photos p ON p.delivery_id = d.id WHERE d.school_id = schools.id)');
                } else {
                    conditions.push('delivery_status = ?');
                    params.push(status);
                }
            }
            if (hasPhotos) {
                conditions.push('EXISTS (SELECT 1 FROM deliveries d JOIN pod_photos p ON p.delivery_id = d.id WHERE d.school_id = schools.id)');
            }
            if (authFilter) {
                if (authFilter === 'with_auth') {
                    conditions.push("COALESCE(\"authorization\", '') != ''");
                } else if (authFilter === 'needs_auth') {
                    conditions.push("(LOWER(COALESCE(\"authorization\",'')) LIKE '%need%' OR LOWER(COALESCE(\"authorization\",'')) LIKE '%lacking%' OR LOWER(COALESCE(\"authorization\",'')) LIKE '%waiting%' OR LOWER(COALESCE(\"authorization\",'')) LIKE '%no picture%')");
                } else if (authFilter === 'with_designation') {
                    conditions.push("(LOWER(COALESCE(\"authorization\",'')) LIKE '%designation%' OR LOWER(COALESCE(\"authorization\",'')) LIKE '%authorization%')");
                } else if (authFilter === 'delivered_remarks') {
                    conditions.push("LOWER(COALESCE(remarks,'')) LIKE '%delivered%' AND LOWER(COALESCE(remarks,'')) NOT LIKE '%not yet%'");
                } else if (authFilter === 'not_delivered_remarks') {
                    conditions.push("LOWER(COALESCE(remarks,'')) LIKE '%not yet%'");
                }
            }
            if (q) {
                conditions.push("(LOWER(school_id) LIKE LOWER(?) OR LOWER(school_name) LIKE LOWER(?) OR LOWER(municipality) LIKE LOWER(?) OR LOWER(division) LIKE LOWER(?) OR LOWER(COALESCE(remarks,'')) LIKE LOWER(?) OR LOWER(COALESCE(\"authorization\",'')) LIKE LOWER(?) OR LOWER(COALESCE(received_by,'')) LIKE LOWER(?))");
                const like = `%${q}%`;
                params.push(like, like, like, like, like, like, like);
            }

            const where = 'WHERE ' + conditions.join(' AND ');
            const countRow = await db.get(`SELECT COUNT(*) as c FROM schools ${where}`, params);

            const orderSql = sortMode === 'photos_first'
                ? `ORDER BY (CASE WHEN EXISTS (SELECT 1 FROM deliveries d JOIN pod_photos p ON p.delivery_id = d.id WHERE d.school_id = schools.id) THEN 1 ELSE 0 END) DESC,
                            COALESCE((SELECT MAX(COALESCE(NULLIF(d.delivered_at, ''), '')) FROM deliveries d WHERE d.school_id = schools.id AND EXISTS (SELECT 1 FROM pod_photos p WHERE p.delivery_id = d.id)), '') DESC,
                            COALESCE((SELECT MAX(d.id) FROM deliveries d WHERE d.school_id = schools.id AND EXISTS (SELECT 1 FROM pod_photos p WHERE p.delivery_id = d.id)), 0) DESC,
                            CASE WHEN delivery_status IN ('Done','Delivered','Completed') THEN 1 ELSE 0 END DESC,
                            COALESCE((SELECT MAX(COALESCE(NULLIF(d.delivered_at, ''), '')) FROM deliveries d WHERE d.school_id = schools.id), '') DESC,
                            id DESC`
                : `ORDER BY pin_verified DESC, CASE WHEN COALESCE("authorization",'') != '' THEN 1 ELSE 0 END DESC, id ASC`;

            const rawSchools = await db.query(
                `SELECT * FROM schools ${where} ${orderSql} LIMIT ? OFFSET ?`,
                [...params, limit, offset]
            );

            // Attach POD photo counts, latest delivery metadata (delivered_at, paper turnover) & latest field delay
            const photoMap = new Map();
            const latestDelMap = new Map();
            const schoolDelayMap = new Map();
            if (rawSchools.length > 0) {
                const ids = rawSchools.map(s => s.id);
                const placeholders = ids.map(() => '?').join(',');
                const pRows = await db.query(
                    `SELECT d.school_id, MAX(d.id) as latest_delivery_id,
                            MAX(CASE WHEN COALESCE(d.signature_data, '') LIKE 'data:image/%' THEN 1 ELSE 0 END) as has_signature,
                            SUM(CASE WHEN p.section = 'delivery' THEN 1 ELSE 0 END) as del_cnt,
                            SUM(CASE WHEN p.section = 'signatory_id' THEN 1 ELSE 0 END) as id_cnt,
                            SUM(CASE WHEN p.audit_status = 'Approved' THEN 1 ELSE 0 END) as app_cnt,
                            SUM(CASE WHEN p.audit_status = 'Rejected' THEN 1 ELSE 0 END) as rej_cnt,
                            SUM(CASE WHEN p.audit_status = 'Pending' THEN 1 ELSE 0 END) as pend_cnt
                     FROM deliveries d
                     LEFT JOIN pod_photos p ON p.delivery_id = d.id
                     WHERE d.school_id IN (${placeholders})
                     GROUP BY d.school_id`,
                    ids
                );
                for (const r of pRows) {
                    photoMap.set(Number(r.school_id), r);
                }

                const delDetailRows = await db.query(
                    `SELECT d.id, d.school_id, d.delivered_at, d.paper_turnover_date, d.paper_turnover_status, d.delivery_status,
                            sh.delivered_at as ship_delivered_at,
                            sh.paper_turnover_date as ship_paper_turnover_date,
                            sh.paper_turnover_status as ship_paper_turnover_status,
                            (SELECT COUNT(*) FROM pod_photos p WHERE p.delivery_id = d.id) as photo_cnt
                     FROM deliveries d
                     LEFT JOIN shipments sh ON sh.id = d.shipment_id
                     WHERE d.school_id IN (${placeholders})
                     ORDER BY CASE WHEN EXISTS (SELECT 1 FROM pod_photos p WHERE p.delivery_id = d.id) THEN 0 ELSE 1 END ASC,
                              CASE WHEN d.delivered_at IS NOT NULL AND d.delivered_at != '' THEN 0 ELSE 1 END ASC,
                              d.delivered_at DESC, d.id DESC`,
                    ids
                );
                for (const dr of delDetailRows) {
                    const sid = Number(dr.school_id);
                    if (!latestDelMap.has(sid)) {
                        latestDelMap.set(sid, dr);
                    }
                }

                const dRows = await db.query(
                    `SELECT fd.*, u.name as driver_name, u.truck_plate
                     FROM field_delays fd
                     LEFT JOIN users u ON u.id = fd.driver_id
                     WHERE fd.project_id = ? AND COALESCE(fd.status, 'Active') != 'Resolved' AND fd.school_id IN (${placeholders})
                     ORDER BY fd.reported_at DESC, fd.id DESC`,
                    [activeProjectId, ...ids]
                );
                for (const dr of dRows) {
                    const sid = Number(dr.school_id);
                    if (!schoolDelayMap.has(sid)) {
                        schoolDelayMap.set(sid, { latest: { ...dr, icon: getDelayCategoryIcon(dr.category) }, count: 1 });
                    } else {
                        schoolDelayMap.get(sid).count += 1;
                    }
                }
            }

            const schools = rawSchools.map(s => {
                const pm = photoMap.get(Number(s.id));
                const ld = latestDelMap.get(Number(s.id));
                const dm = schoolDelayMap.get(Number(s.id));
                const asg = activeAssignmentsMap.get(Number(s.id)) || null;
                const enriched = enrichSchoolDynamicLots(s);
                return {
                    ...enriched,
                    project_code: activeProject.code,
                    project_name: activeProject.name,
                    remarks: s.remarks || '',
                    authorization: s.authorization || '',
                    assigned_driver_id: asg ? asg.driver_id : null,
                    assigned_driver_name: asg ? asg.driver_name : '',
                    assigned_route_id: asg ? asg.route_id : null,
                    latest_delivery_id: ld ? Number(ld.id) : (pm ? Number(pm.latest_delivery_id || 0) : null),
                    delivered_at: formatTimestampIso(ld?.delivered_at || ld?.ship_delivered_at || (isCompletedDeliveryStatus(s.delivery_status) ? s.date_received : null)),
                    paper_turnover_date: formatTimestampIso(ld?.paper_turnover_date || ld?.ship_paper_turnover_date),
                    paper_turnover_status: normalizePaperTurnoverStatus(
                        (ld?.paper_turnover_status === 'Received by Coordinator' ? ld.paper_turnover_status : null)
                        || (ld?.ship_paper_turnover_status === 'Received by Coordinator' ? ld.ship_paper_turnover_status : null)
                        || ld?.paper_turnover_status
                        || ld?.ship_paper_turnover_status,
                        'Pending Hardcopy'
                    ),
                    has_signature: pm ? Boolean(Number(pm.has_signature || 0)) : false,
                    delivery_photos_count: pm ? Number(pm.del_cnt || 0) : 0,
                    id_photos_count: pm ? Number(pm.id_cnt || 0) : 0,
                    approved_photos_count: pm ? Number(pm.app_cnt || 0) : 0,
                    rejected_photos_count: pm ? Number(pm.rej_cnt || 0) : 0,
                    pending_photos_count: pm ? Number(pm.pend_cnt || 0) : 0,
                    latest_delay: dm ? dm.latest : null,
                    delay_count: dm ? dm.count : 0
                };
            });

            // Fetch dynamic distinct regions & divisions for active project
            const regRows = await db.query(
                `SELECT DISTINCT region FROM schools WHERE project_id = ? AND region IS NOT NULL AND region != ''`,
                [activeProjectId]
            );
            const regions = sortRegionNames(regRows.map(r => r.region));

            let divWhere = 'WHERE project_id = ?';
            const divParams = [activeProjectId];
            if (effectiveReg && effectiveReg !== 'All Regions' && effectiveReg !== 'NATIONWIDE') {
                divWhere = 'WHERE project_id = ? AND region = ?';
                divParams.push(effectiveReg);
            }
            const divRows = await db.query(`SELECT DISTINCT division FROM schools ${divWhere} ORDER BY division ASC`, divParams);
            const divisions = divRows.map(d => d.division).filter(Boolean);

            const whRows = await db.query(
                `SELECT DISTINCT warehouse FROM schools WHERE project_id = ? AND warehouse IS NOT NULL AND warehouse != '' ORDER BY warehouse ASC`,
                [activeProjectId]
            );
            const warehouses = whRows.map(w => String(w.warehouse || '').trim()).filter(Boolean);

            return sendJson(res, {
                project: activeProject,
                schools,
                total: Number(countRow?.c || 0),
                page,
                limit,
                regions,
                divisions,
                warehouses
            }, 200, { 'Cache-Control': 'no-store' });
        }

        // 3B. Manually Add a Single School (Scoped to Active Project + RBAC + Dynamic Region Sync)
        if (pathname === '/api/v1/schools' && method === 'POST') {
            if (!requireApiPermission(res, authUser, ['manage_routes', 'manage_shipments'])) return;

            try {
                const body = await readJsonBody(req);
                const schoolId = String(body.school_id ?? '').trim();
                if (!/^\d{6}$/.test(schoolId)) {
                    return sendJson(res, { error: 'DepEd School ID must be exactly 6 numeric digits (e.g., 123456).' }, 400);
                }

                const schoolName = String(body.school_name ?? '').trim();
                if (!schoolName) {
                    return sendJson(res, { error: 'School Name is required.' }, 400);
                }

                const rawRegionInput = String(
                    body.region === '__NEW__'
                        ? (body.new_region ?? '')
                        : (body.new_region ? body.new_region : (body.region ?? ''))
                ).trim();
                const normalizedInputRegion = normalizeRegionName(rawRegionInput);
                const isLockedRegionCoord = authUser.role === 'Region Coordinator' && authUser.assigned_region && authUser.assigned_region !== 'All Regions';
                const effectiveReg = getEffectiveRegion(normalizedInputRegion);

                if (isLockedRegionCoord && normalizedInputRegion && normalizedInputRegion.toLowerCase() !== effectiveReg.toLowerCase()) {
                    return sendJson(res, {
                        error: `Access denied: Region Coordinators can only add schools within their assigned region (${effectiveReg}).`
                    }, 403);
                }

                const region = isLockedRegionCoord ? effectiveReg : normalizedInputRegion;
                if (!region || region === 'All Regions' || region === 'NATIONWIDE' || region === '__NEW__') {
                    return sendJson(res, { error: 'Region is required. Select an existing region or enter a new region name.' }, 400);
                }

                const division = String(body.division ?? '').trim();
                if (!division) {
                    return sendJson(res, { error: 'Division is required.' }, 400);
                }

                const municipality = String(body.municipality ?? '').trim();
                if (!municipality) {
                    return sendJson(res, { error: 'Municipality is required.' }, 400);
                }

                const barangay = String(body.barangay ?? '').trim() || 'Poblacion';
                const completeAddress = String(body.complete_address ?? '').trim()
                    || [barangay, municipality, division, region].filter(Boolean).join(', ');

                const hasLat = body.latitude !== undefined && body.latitude !== null && String(body.latitude).trim() !== '';
                const hasLng = body.longitude !== undefined && body.longitude !== null && String(body.longitude).trim() !== '';
                if (hasLat !== hasLng) {
                    return sendJson(res, { error: 'Please provide both Latitude and Longitude, or leave both blank.' }, 400);
                }

                let latitude = 10.3157;
                let longitude = 123.8854;
                let pinVerified = 0;
                if (hasLat && hasLng) {
                    const latNum = Number(body.latitude);
                    const lngNum = Number(body.longitude);
                    if (!Number.isFinite(latNum) || !Number.isFinite(lngNum) || latNum < -90 || latNum > 90 || lngNum < -180 || lngNum > 180) {
                        return sendJson(res, { error: 'Valid Latitude (-90 to 90) and Longitude (-180 to 180) are required.' }, 400);
                    }
                    latitude = Number(latNum.toFixed(6));
                    longitude = Number(lngNum.toFixed(6));
                    pinVerified = 1;
                }

                const contactPerson = String(body.contact_person ?? '').trim();
                const contactNumber = String(body.contact_number ?? '').trim();
                const warehouse = String(body.warehouse ?? '').trim() || 'Cebu Hub';

                const rawStatus = String(body.delivery_status ?? 'Pending').trim();
                const validStatuses = ['Pending', 'In-Transit', 'Done', 'Rejected'];
                const deliveryStatus = validStatuses.find(s => s.toLowerCase() === rawStatus.toLowerCase()) || 'Pending';
                const today = new Date().toISOString().slice(0, 10);
                const dateReceived = deliveryStatus === 'Done' ? (String(body.date_received ?? '').trim() || today) : '';
                const remarks = String(body.remarks ?? '').trim() || (deliveryStatus === 'Done' ? 'Delivered' : '');

                const rawTotalCartons = body.total_cartons !== undefined && body.total_cartons !== null && String(body.total_cartons).trim() !== ''
                    ? Number(body.total_cartons)
                    : 0;
                if (!Number.isFinite(rawTotalCartons) || rawTotalCartons < 0) {
                    return sendJson(res, { error: 'Total Cartons must be a non-negative number.' }, 400);
                }

                const lotsInput = body.lot_allocations !== undefined ? body.lot_allocations : (body.assigned_lots ?? body.lot_no ?? '');
                const { lotAllocations, assignedLotsLabel, totalCartons } = parseManualLotsInput(lotsInput, rawTotalCartons);
                const lot2Carton = Number(lotAllocations['LOT 2'] || 0);
                const lot9Carton = Number(lotAllocations['LOT 9'] || 0);
                const lot11Carton = Number(lotAllocations['LOT 11'] || 0);

                // Enforce unique (project_id, school_id) with a friendly duplicate error message
                const duplicate = await db.get(
                    'SELECT id, school_name, region FROM schools WHERE project_id = ? AND school_id = ?',
                    [activeProjectId, schoolId]
                );
                if (duplicate) {
                    return sendJson(res, {
                        error: `Duplicate School ID: "${schoolId}" already exists in ${activeProject.name} (${duplicate.school_name}, ${duplicate.region}). Each DepEd School ID must be unique per project.`
                    }, 409);
                }

                // Check whether this region already exists in the active project
                const existingRegionRow = await db.get(
                    'SELECT 1 as found FROM schools WHERE project_id = ? AND region = ? LIMIT 1',
                    [activeProjectId, region]
                );
                const isNewRegion = !existingRegionRow;

                const ins = await db.run(
                    `INSERT INTO schools (
                        project_id, school_id, school_name, region, division, municipality, barangay, complete_address,
                        latitude, longitude, contract_no, lot_no, contact_person, contact_number,
                        lot2_carton, lot9_carton, lot11_carton,
                        lot_allocations, assigned_lots_label, total_cartons, warehouse,
                        delivery_status, date_received, remarks, in_target_region, pin_verified
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)`,
                    [
                        activeProjectId,
                        schoolId,
                        schoolName,
                        region,
                        division,
                        municipality,
                        barangay,
                        completeAddress,
                        latitude,
                        longitude,
                        String(activeProject.contract_no || '').trim(),
                        assignedLotsLabel,
                        contactPerson,
                        contactNumber,
                        lot2Carton,
                        lot9Carton,
                        lot11Carton,
                        JSON.stringify(lotAllocations),
                        assignedLotsLabel,
                        totalCartons,
                        warehouse,
                        deliveryStatus,
                        dateReceived,
                        remarks,
                        pinVerified
                    ]
                );

                if (isNewRegion) {
                    await db.syncProjectRegionsJson(activeProjectId);
                    await db.ensureProjectChatChannels(activeProjectId);
                }

                // Optionally sync contact person & phone across all other contracts sharing this DepEd School ID
                let syncedContractsCount = 0;
                if (body.sync_contact_across_contracts && (contactPerson || contactNumber)) {
                    const syncRes = await db.run(
                        `UPDATE schools
                         SET contact_person = ?, contact_number = ?, received_by = ?, received_contact = ?
                         WHERE school_id = ? AND id != ?`,
                        [contactPerson, contactNumber, contactPerson, contactNumber, schoolId, ins.lastInsertRowid]
                    );
                    syncedContractsCount = Number(syncRes?.changes || 0);
                }

                const createdRow = await db.get('SELECT * FROM schools WHERE id = ? AND project_id = ?', [ins.lastInsertRowid, activeProjectId]);
                const enriched = enrichSchoolDynamicLots(createdRow);

                return sendJson(res, {
                    ok: true,
                    school: {
                        ...enriched,
                        project_code: activeProject.code,
                        project_name: activeProject.name,
                        remarks: createdRow?.remarks || '',
                        authorization: createdRow?.authorization || ''
                    },
                    region_added: isNewRegion,
                    synced_contracts_count: syncedContractsCount
                }, 201);
            } catch (err) {
                const msg = String(err?.message || '');
                if (/UNIQUE constraint failed|duplicate key|ER_DUP_ENTRY/i.test(msg)) {
                    return sendJson(res, {
                        error: `Duplicate School ID: this DepEd School ID already exists in ${activeProject.name}.`
                    }, 409);
                }
                return sendJson(res, { error: msg || 'Failed to add school.' }, 400);
            }
        }

        // 3B2. Edit an Existing School (Scoped to Active Project + Staff RBAC + Cross-Contract Contact Sync)
        const schoolCrudMatch = pathname.match(/^\/api\/v1\/schools\/(\d+)$/);
        if (schoolCrudMatch && method === 'PUT') {
            if (!requireApiPermission(res, authUser, ['manage_routes', 'manage_shipments'])) return;
            const schoolDbId = Number(schoolCrudMatch[1]);
            const existing = await db.get('SELECT * FROM schools WHERE id = ? AND project_id = ?', [schoolDbId, activeProjectId]);
            if (!existing) {
                return sendJson(res, { error: 'School not found in active project.' }, 404);
            }
            const isLockedRegionCoord = authUser.role === 'Region Coordinator' && authUser.assigned_region && authUser.assigned_region !== 'All Regions';
            if (isLockedRegionCoord && existing.region !== authUser.assigned_region) {
                return sendJson(res, { error: 'Access denied: school is outside your assigned region.' }, 403);
            }

            try {
                const body = await readJsonBody(req);
                const schoolName = String(body.school_name ?? existing.school_name ?? '').trim();
                if (!schoolName) {
                    return sendJson(res, { error: 'School Name is required.' }, 400);
                }

                const rawRegionInput = String(
                    body.region === '__NEW__'
                        ? (body.new_region ?? '')
                        : (body.new_region ? body.new_region : (body.region ?? existing.region ?? ''))
                ).trim();
                const normalizedInputRegion = normalizeRegionName(rawRegionInput);
                const effectiveReg = getEffectiveRegion(normalizedInputRegion);

                if (isLockedRegionCoord && normalizedInputRegion && normalizedInputRegion.toLowerCase() !== effectiveReg.toLowerCase()) {
                    return sendJson(res, {
                        error: `Access denied: Region Coordinators can only keep schools within their assigned region (${effectiveReg}).`
                    }, 403);
                }

                const region = isLockedRegionCoord ? effectiveReg : (normalizedInputRegion || existing.region);
                if (!region || region === 'All Regions' || region === 'NATIONWIDE' || region === '__NEW__') {
                    return sendJson(res, { error: 'Region is required.' }, 400);
                }

                const division = String(body.division ?? existing.division ?? '').trim();
                if (!division) return sendJson(res, { error: 'Division is required.' }, 400);
                const municipality = String(body.municipality ?? existing.municipality ?? '').trim();
                if (!municipality) return sendJson(res, { error: 'Municipality is required.' }, 400);
                const barangay = String(body.barangay ?? existing.barangay ?? '').trim() || 'Poblacion';
                const completeAddress = String(body.complete_address ?? existing.complete_address ?? '').trim()
                    || [barangay, municipality, division, region].filter(Boolean).join(', ');

                const hasLat = body.latitude !== undefined && body.latitude !== null && String(body.latitude).trim() !== '';
                const hasLng = body.longitude !== undefined && body.longitude !== null && String(body.longitude).trim() !== '';
                if (hasLat !== hasLng) {
                    return sendJson(res, { error: 'Please provide both Latitude and Longitude, or leave both blank.' }, 400);
                }

                let latitude = Number(existing.latitude || 10.3157);
                let longitude = Number(existing.longitude || 123.8854);
                let pinVerified = Number(existing.pin_verified || 0);
                if (hasLat && hasLng) {
                    const latNum = Number(body.latitude);
                    const lngNum = Number(body.longitude);
                    if (!Number.isFinite(latNum) || !Number.isFinite(lngNum) || latNum < -90 || latNum > 90 || lngNum < -180 || lngNum > 180) {
                        return sendJson(res, { error: 'Valid Latitude (-90 to 90) and Longitude (-180 to 180) are required.' }, 400);
                    }
                    const nextLat = Number(latNum.toFixed(6));
                    const nextLng = Number(lngNum.toFixed(6));
                    if (Math.abs(nextLat - latitude) > 1e-6 || Math.abs(nextLng - longitude) > 1e-6) {
                        pinVerified = 1;
                    }
                    latitude = nextLat;
                    longitude = nextLng;
                }

                const contactPerson = body.contact_person !== undefined
                    ? String(body.contact_person ?? '').trim()
                    : String(existing.contact_person ?? '').trim();
                const contactNumber = body.contact_number !== undefined
                    ? String(body.contact_number ?? '').trim()
                    : String(existing.contact_number ?? '').trim();
                const nextReceivedBy = body.contact_person !== undefined ? contactPerson : String(existing.received_by ?? '');
                const nextReceivedContact = body.contact_number !== undefined ? contactNumber : String(existing.received_contact ?? '');

                const warehouse = body.warehouse !== undefined
                    ? (String(body.warehouse ?? '').trim() || 'Cebu Hub')
                    : (existing.warehouse || 'Cebu Hub');

                const rawStatus = String(body.delivery_status ?? existing.delivery_status ?? 'Pending').trim();
                const validStatuses = ['Pending', 'In-Transit', 'Done', 'Rejected'];
                const deliveryStatus = validStatuses.find(s => s.toLowerCase() === rawStatus.toLowerCase()) || existing.delivery_status || 'Pending';

                const rawTotalCartons = body.total_cartons !== undefined && body.total_cartons !== null && String(body.total_cartons).trim() !== ''
                    ? Number(body.total_cartons)
                    : Number(existing.total_cartons || 0);
                if (!Number.isFinite(rawTotalCartons) || rawTotalCartons < 0) {
                    return sendJson(res, { error: 'Total Cartons must be a non-negative number.' }, 400);
                }

                let lotAllocations = parseJsonSafe(existing.lot_allocations, {});
                let assignedLotsLabel = existing.assigned_lots_label || existing.lot_no || '';
                let totalCartons = Math.max(0, Math.round(rawTotalCartons));
                if (body.lot_allocations !== undefined || body.assigned_lots !== undefined || body.lot_no !== undefined) {
                    const lotsInput = body.lot_allocations !== undefined ? body.lot_allocations : (body.assigned_lots ?? body.lot_no ?? '');
                    const parsedLots = parseManualLotsInput(lotsInput, totalCartons);
                    lotAllocations = parsedLots.lotAllocations;
                    assignedLotsLabel = parsedLots.assignedLotsLabel;
                    totalCartons = parsedLots.totalCartons;
                }
                const lot2Carton = Number(lotAllocations['LOT 2'] || 0);
                const lot9Carton = Number(lotAllocations['LOT 9'] || 0);
                const lot11Carton = Number(lotAllocations['LOT 11'] || 0);

                const regionChanged = String(existing.region || '') !== region;

                await db.run(
                    `UPDATE schools SET
                        school_name = ?,
                        region = ?,
                        division = ?,
                        municipality = ?,
                        barangay = ?,
                        complete_address = ?,
                        latitude = ?,
                        longitude = ?,
                        pin_verified = ?,
                        contact_person = ?,
                        contact_number = ?,
                        received_by = ?,
                        received_contact = ?,
                        lot_no = ?,
                        lot_allocations = ?,
                        assigned_lots_label = ?,
                        lot2_carton = ?,
                        lot9_carton = ?,
                        lot11_carton = ?,
                        total_cartons = ?,
                        warehouse = ?,
                        delivery_status = ?
                     WHERE id = ? AND project_id = ?`,
                    [
                        schoolName,
                        region,
                        division,
                        municipality,
                        barangay,
                        completeAddress,
                        latitude,
                        longitude,
                        pinVerified,
                        contactPerson,
                        contactNumber,
                        nextReceivedBy,
                        nextReceivedContact,
                        assignedLotsLabel,
                        JSON.stringify(lotAllocations),
                        assignedLotsLabel,
                        lot2Carton,
                        lot9Carton,
                        lot11Carton,
                        totalCartons,
                        warehouse,
                        deliveryStatus,
                        schoolDbId,
                        activeProjectId
                    ]
                );

                if (regionChanged) {
                    await db.syncProjectRegionsJson(activeProjectId);
                    await db.ensureProjectChatChannels(activeProjectId);
                }

                let syncedContractsCount = 0;
                if (body.sync_contact_across_contracts && existing.school_id) {
                    const syncRes = await db.run(
                        `UPDATE schools
                         SET contact_person = ?, contact_number = ?, received_by = ?, received_contact = ?
                         WHERE school_id = ? AND id != ?`,
                        [contactPerson, contactNumber, contactPerson, contactNumber, existing.school_id, schoolDbId]
                    );
                    syncedContractsCount = Number(syncRes?.changes || 0);
                }

                const updatedRow = await db.get('SELECT * FROM schools WHERE id = ? AND project_id = ?', [schoolDbId, activeProjectId]);
                const enriched = enrichSchoolDynamicLots(updatedRow);
                return sendJson(res, {
                    ok: true,
                    school: {
                        ...enriched,
                        project_code: activeProject.code,
                        project_name: activeProject.name,
                        remarks: updatedRow?.remarks || '',
                        authorization: updatedRow?.authorization || ''
                    },
                    region_changed: regionChanged,
                    synced_contracts_count: syncedContractsCount
                });
            } catch (err) {
                return sendJson(res, { error: err?.message || 'Failed to update school.' }, 400);
            }
        }

        // 3C. Delete a School (Scoped to Active Project + Staff RBAC + Dynamic Region Cleanup)
        const deleteSchoolMatch = schoolCrudMatch;
        if (deleteSchoolMatch && method === 'DELETE') {
            if (!requireApiPermission(res, authUser, ['manage_routes', 'manage_shipments'])) return;
            const schoolDbId = Number(deleteSchoolMatch[1]);
            const existing = await db.get('SELECT * FROM schools WHERE id = ? AND project_id = ?', [schoolDbId, activeProjectId]);
            if (!existing) {
                return sendJson(res, { error: 'School not found in active project.' }, 404);
            }
            if (authUser.role === 'Region Coordinator' && authUser.assigned_region && authUser.assigned_region !== 'All Regions' && existing.region !== authUser.assigned_region) {
                return sendJson(res, { error: 'Access denied: school is outside your assigned region.' }, 403);
            }

            const schoolDels = await db.query('SELECT id FROM deliveries WHERE school_id = ?', [schoolDbId]);
            for (const sd of schoolDels) {
                await db.run('DELETE FROM pod_photos WHERE delivery_id = ?', [sd.id]);
                await db.run('DELETE FROM iar_documents WHERE delivery_id = ?', [sd.id]);
            }
            await db.run('DELETE FROM deliveries WHERE school_id = ?', [schoolDbId]);
            await db.run('DELETE FROM field_delays WHERE school_id = ?', [schoolDbId]);
            await db.run('DELETE FROM route_stops WHERE school_id = ?', [schoolDbId]);
            await db.run('DELETE FROM schools WHERE id = ? AND project_id = ?', [schoolDbId, activeProjectId]);

            const remainingInRegion = await db.get(
                'SELECT 1 as found FROM schools WHERE project_id = ? AND region = ? LIMIT 1',
                [activeProjectId, existing.region]
            );
            if (!remainingInRegion) {
                await db.syncProjectRegionsJson(activeProjectId);
                await db.ensureProjectChatChannels(activeProjectId);
            }

            return sendJson(res, { ok: true, deleted_id: schoolDbId, school_id: existing.school_id });
        }

        // 3D. Open-Meteo School Weather Forecast Proxy (Zero-API-Key, 30-min In-Memory Cache)
        if (pathname === '/api/v1/weather' && method === 'GET') {
            const rawLat = url.searchParams.get('lat');
            const rawLng = url.searchParams.get('lng');
            if (rawLat === null || rawLng === null || rawLat.trim() === '' || rawLng.trim() === '') {
                return sendJson(res, { error: 'Query parameters lat and lng are required.' }, 400);
            }
            const lat = Number(rawLat);
            const lng = Number(rawLng);
            if (!Number.isFinite(lat) || !Number.isFinite(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
                return sendJson(res, { error: 'Valid numeric latitude (-90 to 90) and longitude (-180 to 180) are required.' }, 400);
            }
            try {
                const weather = await fetchOpenMeteoForecast(lat, lng);
                return sendJson(res, weather);
            } catch (err) {
                return sendJson(res, {
                    error: 'Weather forecast temporarily unavailable.',
                    details: err?.message || 'Upstream request failed'
                }, 502);
            }
        }

        // 4. Pin-Drop Editor: Save Updated School Coordinates (Scoped to Active Project + Staff RBAC)
        const coordMatch = pathname.match(/^\/api\/v1\/schools\/(\d+)\/coordinates$/);
        if (coordMatch && method === 'PATCH') {
            if (!requireApiPermission(res, authUser, ['manage_routes', 'manage_shipments'])) return;
            const schoolDbId = Number(coordMatch[1]);
            const existing = await db.get('SELECT * FROM schools WHERE id = ? AND project_id = ?', [schoolDbId, activeProjectId]);
            if (!existing) return sendJson(res, { error: 'School not found in active project.' }, 404);
            if (authUser.role === 'Region Coordinator' && authUser.assigned_region && authUser.assigned_region !== 'All Regions' && existing.region !== authUser.assigned_region) {
                return sendJson(res, { error: 'Access denied: school is outside your assigned region.' }, 403);
            }
            const body = await readJsonBody(req);
            const lat = Number(body.latitude);
            const lng = Number(body.longitude);
            if (!Number.isFinite(lat) || !Number.isFinite(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
                return sendJson(res, { error: 'Valid latitude and longitude are required.' }, 400);
            }
            await db.run('UPDATE schools SET latitude = ?, longitude = ?, pin_verified = 1 WHERE id = ? AND project_id = ?', [lat, lng, schoolDbId, activeProjectId]);
            const updated = await db.get('SELECT * FROM schools WHERE id = ? AND project_id = ?', [schoolDbId, activeProjectId]);
            return sendJson(res, { ok: true, school: updated });
        }

        // 5. Inline School Delivery Status, Remarks & Authorization Update (Scoped to Active Project + Staff RBAC)
        const statusMatch = pathname.match(/^\/api\/v1\/schools\/(\d+)\/(status|details)$/);
        if (statusMatch && method === 'PATCH') {
            if (!requireApiPermission(res, authUser, ['manage_routes', 'manage_shipments'])) return;
            const schoolDbId = Number(statusMatch[1]);
            const body = await readJsonBody(req);
            const existing = await db.get('SELECT * FROM schools WHERE id = ? AND project_id = ?', [schoolDbId, activeProjectId]);
            if (!existing) return sendJson(res, { error: 'School not found in active project.' }, 404);
            if (authUser.role === 'Region Coordinator' && authUser.assigned_region && authUser.assigned_region !== 'All Regions' && existing.region !== authUser.assigned_region) {
                return sendJson(res, { error: 'Access denied: school is outside your assigned region.' }, 403);
            }

            const today = new Date().toISOString().slice(0, 10);
            const nextStatus = body.delivery_status !== undefined ? String(body.delivery_status) : (existing.delivery_status || 'Pending');
            let nextRemarks = body.remarks !== undefined ? String(body.remarks) : (existing.remarks || '');
            if (body.remarks === undefined && body.delivery_status !== undefined) {
                if (nextStatus === 'Done' && (!nextRemarks || /not yet/i.test(nextRemarks))) nextRemarks = 'Delivered';
                if (nextStatus === 'Pending' && !nextRemarks) nextRemarks = 'Not yet delivered';
            }
            const nextAuth = body.authorization !== undefined ? String(body.authorization) : (existing.authorization || '');
            const nextDate = nextStatus === 'Done' ? (body.date_received || existing.date_received || today) : (body.date_received !== undefined ? String(body.date_received) : (existing.date_received || ''));
            const nextRecBy = body.received_by !== undefined ? String(body.received_by) : (existing.received_by || '');
            const nextRecPos = body.received_position !== undefined ? String(body.received_position) : (existing.received_position || '');
            const nextRecContact = body.received_contact !== undefined ? String(body.received_contact) : (existing.received_contact || '');

            await db.run(
                `UPDATE schools SET
                    delivery_status = ?,
                    remarks = ?,
                    "authorization" = ?,
                    date_received = ?,
                    received_by = ?,
                    received_position = ?,
                    received_contact = ?
                 WHERE id = ? AND project_id = ?`,
                [nextStatus, nextRemarks, nextAuth, nextDate, nextRecBy, nextRecPos, nextRecContact, schoolDbId, activeProjectId]
            );
            const updated = await db.get('SELECT * FROM schools WHERE id = ? AND project_id = ?', [schoolDbId, activeProjectId]);
            return sendJson(res, { ok: true, school: updated });
        }

        // 6. Active Route & Stops (for Route Planner & Driver PWA — joins Project badges on every stop!)
        if (pathname === '/api/v1/routes/active' && method === 'GET') {
            const reqDriverId = url.searchParams.get('driver_id');
            const isDriverCaller = isDriverRole(authUser.role) || Boolean(reqDriverId);
            const targetDrvId = reqDriverId ? Number(reqDriverId) : (isDriverRole(authUser.role) ? authUser.id : null);

            let route = null;
            let stops = [];

            if (isDriverCaller && targetDrvId) {
                // Driver PWA: show all stops from driver's active routes (supports mixed-contract routes!)
                route = await db.get('SELECT * FROM routes WHERE driver_id = ? ORDER BY id DESC LIMIT 1', [targetDrvId]);
                if (route) {
                    stops = await db.query(
                        `SELECT s.*, s.id as school_db_id, rs.stop_order, rs.status as stop_status,
                                p.code as project_code, p.name as project_name, p.contract_no as project_contract_no,
                                p.cargo_type as project_cargo_type, p.client_name as project_client
                         FROM route_stops rs
                         JOIN schools s ON s.id = rs.school_id
                         LEFT JOIN projects p ON p.id = s.project_id
                         WHERE rs.route_id = ?
                         ORDER BY rs.stop_order ASC`,
                        [route.id]
                    );
                }
            } else {
                // Admin / Route Planner: scoped to activeProjectId
                route = await db.get('SELECT * FROM routes WHERE project_id = ? ORDER BY id DESC LIMIT 1', [activeProjectId]);
                if (route) {
                    stops = await db.query(
                        `SELECT s.*, s.id as school_db_id, rs.stop_order, rs.status as stop_status,
                                p.code as project_code, p.name as project_name, p.contract_no as project_contract_no,
                                p.cargo_type as project_cargo_type, p.client_name as project_client
                         FROM route_stops rs
                         JOIN schools s ON s.id = rs.school_id
                         LEFT JOIN projects p ON p.id = s.project_id
                         WHERE rs.route_id = ? AND s.project_id = ?
                         ORDER BY rs.stop_order ASC`,
                        [route.id, activeProjectId]
                    );
                }
            }
            const routeReg = route?.region && route.region !== 'All Regions' ? route.region : '';
            const coord = (routeReg
                ? await db.get(
                    "SELECT name, email, phone, assigned_region FROM users WHERE role = 'Region Coordinator' AND assigned_region = ? LIMIT 1",
                    [routeReg]
                )
                : null)
                || await db.get("SELECT name, email, phone, assigned_region FROM users WHERE role = 'Region Coordinator' LIMIT 1")
                || await db.get("SELECT name, email, phone, assigned_region FROM users WHERE role = 'Super Admin' LIMIT 1");

            const stopDelayMap = new Map();
            const stopDeliveryMetaMap = new Map();
            if (stops.length > 0) {
                const stopIds = stops.map(s => Number(s.school_db_id || s.id)).filter(Boolean);
                if (stopIds.length > 0) {
                    const ph = stopIds.map(() => '?').join(',');
                    const dRows = await db.query(
                        `SELECT fd.*, u.name as driver_name FROM field_delays fd
                         LEFT JOIN users u ON u.id = fd.driver_id
                         WHERE fd.school_id IN (${ph}) AND COALESCE(fd.status, 'Active') != 'Resolved'
                         ORDER BY fd.reported_at DESC, fd.id DESC`,
                        stopIds
                    );
                    for (const dr of dRows) {
                        const sid = Number(dr.school_id);
                        if (!stopDelayMap.has(sid)) {
                            stopDelayMap.set(sid, { ...dr, icon: getDelayCategoryIcon(dr.category) });
                        }
                    }

                    const delRows = await db.query(
                        `SELECT d.id, d.school_id, d.delivered_at, d.recipient_name, d.recipient_designation, d.recipient_contact,
                                CASE WHEN COALESCE(d.signature_data, '') LIKE 'data:image/%' THEN 1 ELSE 0 END as has_signature,
                                (SELECT COUNT(*) FROM pod_photos p WHERE p.delivery_id = d.id) as photos_count
                         FROM deliveries d
                         WHERE d.school_id IN (${ph})
                         ORDER BY d.id DESC`,
                        stopIds
                    );
                    for (const dRow of delRows) {
                        const sid = Number(dRow.school_id);
                        if (!stopDeliveryMetaMap.has(sid)) {
                            stopDeliveryMetaMap.set(sid, {
                                delivery_id: Number(dRow.id),
                                delivered_at: dRow.delivered_at || '',
                                recipient_name: dRow.recipient_name || '',
                                recipient_designation: dRow.recipient_designation || '',
                                recipient_contact: dRow.recipient_contact || '',
                                photos_count: Number(dRow.photos_count || 0),
                                has_signature: Boolean(Number(dRow.has_signature || 0))
                            });
                        }
                    }
                }
            }

            return sendJson(res, {
                route,
                stops: stops.map(s => {
                    const sid = Number(s.school_db_id || s.id);
                    const delMeta = stopDeliveryMetaMap.get(sid) || null;
                    return {
                        ...enrichSchoolDynamicLots(s),
                        delivered_at: delMeta?.delivered_at || s.date_received || '',
                        photos_count: delMeta ? delMeta.photos_count : 0,
                        has_signature: delMeta ? delMeta.has_signature : false,
                        delivery_recipient_name: delMeta?.recipient_name || s.received_by || '',
                        latest_delay: stopDelayMap.get(sid) || null
                    };
                }),
                project: activeProject,
                coordinator: coord || { name: 'GKE Dispatch HQ', phone: '', assigned_region: routeReg || 'All Regions' }
            });
        }

        // 6A. Lightweight Driver Sync Status Verification Endpoint (used by PWA "Check Sync" button)
        if (pathname === '/api/v1/driver/sync-status' && method === 'GET') {
            const reqDriverId = url.searchParams.get('driver_id');
            const targetDrvId = isDriverRole(authUser.role)
                ? Number(authUser.id)
                : Number(reqDriverId || authUser.id);

            const route = await db.get('SELECT * FROM routes WHERE driver_id = ? ORDER BY id DESC LIMIT 1', [targetDrvId]);
            let stops = [];
            if (route) {
                stops = await db.query(
                    `SELECT s.id as school_db_id, s.project_id, s.school_id, s.school_name,
                            s.delivery_status, s.received_by, s.date_received, s.total_cartons,
                            rs.stop_order, rs.status as stop_status,
                            p.code as project_code
                     FROM route_stops rs
                     JOIN schools s ON s.id = rs.school_id
                     LEFT JOIN projects p ON p.id = s.project_id
                     WHERE rs.route_id = ?
                     ORDER BY rs.stop_order ASC`,
                    [route.id]
                );
            }

            const deliveryMeta = new Map();
            if (stops.length > 0) {
                const stopIds = stops.map(s => Number(s.school_db_id)).filter(Boolean);
                if (stopIds.length > 0) {
                    const ph = stopIds.map(() => '?').join(',');
                    const dRows = await db.query(
                        `SELECT d.id, d.school_id, d.delivered_at, d.recipient_name,
                                CASE WHEN COALESCE(d.signature_data, '') LIKE 'data:image/%' THEN 1 ELSE 0 END as has_signature,
                                (SELECT COUNT(*) FROM pod_photos p WHERE p.delivery_id = d.id) as photos_count
                         FROM deliveries d
                         WHERE d.school_id IN (${ph})
                         ORDER BY d.id DESC`,
                        stopIds
                    );
                    for (const dr of dRows) {
                        const sid = Number(dr.school_id);
                        if (!deliveryMeta.has(sid)) {
                            deliveryMeta.set(sid, {
                                delivered_at: dr.delivered_at || '',
                                recipient_name: dr.recipient_name || '',
                                photos_count: Number(dr.photos_count || 0),
                                has_signature: Boolean(Number(dr.has_signature || 0))
                            });
                        }
                    }
                }
            }

            const isStopDone = (st) => {
                const norm = String(st?.stop_status || st?.delivery_status || '').toLowerCase();
                return norm === 'done' || norm === 'delivered' || norm === 'completed';
            };
            const deliveredSchools = stops.filter(isStopDone).map(s => {
                const meta = deliveryMeta.get(Number(s.school_db_id)) || {};
                return {
                    school_db_id: Number(s.school_db_id),
                    project_id: Number(s.project_id || 1),
                    project_code: s.project_code || 'SME2',
                    school_id: s.school_id,
                    school_name: s.school_name,
                    received_by: meta.recipient_name || s.received_by || '',
                    delivered_at: meta.delivered_at || s.date_received || '',
                    photos_count: Number(meta.photos_count || 0),
                    has_signature: Boolean(meta.has_signature)
                };
            });

            return sendJson(res, {
                ok: true,
                driver_id: targetDrvId,
                route_id: route ? Number(route.id) : null,
                total_stops: stops.length,
                synced_stops: deliveredSchools.length,
                remaining_stops: Math.max(0, stops.length - deliveredSchools.length),
                delivered_schools: deliveredSchools,
                server_time: new Date().toISOString()
            });
        }

        // Helper: recalculate a specific shipment's total_cartons from its real linked deliveries + schools
        const recalcShipmentTotals = async (shipmentId) => {
            if (!shipmentId) return { school_count: 0, total_cartons: 0 };
            const agg = await db.get(
                `SELECT COUNT(DISTINCT d.school_id) as c,
                        COALESCE(SUM(COALESCE(NULLIF(sc.total_cartons, 0), d.total_cartons, 0)), 0) as ctns
                 FROM deliveries d
                 LEFT JOIN schools sc ON sc.id = d.school_id
                 WHERE d.shipment_id = ?`,
                [Number(shipmentId)]
            );
            const schoolCount = Number(agg?.c || 0);
            const totalCartons = Number(agg?.ctns || 0);
            await db.run('UPDATE shipments SET total_cartons = ? WHERE id = ?', [totalCartons, Number(shipmentId)]);
            return { school_count: schoolCount, total_cartons: totalCartons };
        };

        // Helper: sync a driver's sole active shipment carton totals & deliveries when driver-wide route stops change
        // (When a driver has multiple distinct shipments, never merge other shipments' stops into one shipment!)
        const syncDriverActiveShipmentFromRoute = async (driverId, projectId) => {
            if (!driverId) return;
            const driverShips = await db.query(
                'SELECT id FROM shipments WHERE project_id = ? AND driver_id = ? ORDER BY id DESC',
                [Number(projectId), Number(driverId)]
            );
            if (driverShips.length !== 1) return;
            const ship = driverShips[0];
            const route = await db.get(
                'SELECT * FROM routes WHERE driver_id = ? AND project_id = ? ORDER BY id DESC LIMIT 1',
                [Number(driverId), Number(projectId)]
            ) || await db.get('SELECT * FROM routes WHERE driver_id = ? ORDER BY id DESC LIMIT 1', [Number(driverId)]);
            if (!route) return;
            const stops = await db.query(
                `SELECT rs.school_id, rs.stop_order, rs.status, s.total_cartons, s.assigned_lots_label, s.lot_no, s.contact_person, s.contact_position, s.contact_number
                 FROM route_stops rs
                 JOIN schools s ON s.id = rs.school_id
                 WHERE rs.route_id = ? AND s.project_id = ?
                 ORDER BY rs.stop_order ASC`,
                [route.id, Number(projectId)]
            );

            const stopSchoolIds = new Set(stops.map(st => Number(st.school_id)));
            for (const st of stops) {
                const existingDel = await db.get(
                    'SELECT id FROM deliveries WHERE shipment_id = ? AND school_id = ? LIMIT 1',
                    [ship.id, st.school_id]
                );
                if (existingDel) {
                    await db.run(
                        'UPDATE deliveries SET stop_order = ?, total_cartons = ? WHERE id = ?',
                        [st.stop_order, Number(st.total_cartons || 0), existingDel.id]
                    );
                } else {
                    await db.run(
                        `INSERT INTO deliveries (project_id, shipment_id, driver_id, school_id, stop_order, cargo_description, delivery_status, recipient_name, recipient_designation, recipient_contact, total_cartons, status_details)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Synced from Active Route')`,
                        [
                            Number(projectId), ship.id, Number(driverId), st.school_id, st.stop_order,
                            `${st.assigned_lots_label || st.lot_no || 'Cargo'} (${Number(st.total_cartons || 0)} ctns)`,
                            st.status === 'Done' ? 'Delivered' : (st.status || 'Pending'),
                            st.contact_person || 'Property Custodian',
                            st.contact_position || 'Property Custodian',
                            st.contact_number || '',
                            Number(st.total_cartons || 0)
                        ]
                    );
                }
            }
            const shipDels = await db.query('SELECT id, school_id, delivery_status FROM deliveries WHERE shipment_id = ?', [ship.id]);
            for (const d of shipDels) {
                if (!stopSchoolIds.has(Number(d.school_id)) && !['Delivered', 'Done', 'Completed'].includes(d.delivery_status)) {
                    const hasPhotos = Number((await db.get('SELECT COUNT(*) as c FROM pod_photos WHERE delivery_id = ?', [d.id]))?.c || 0);
                    if (hasPhotos === 0) {
                        await db.run('DELETE FROM deliveries WHERE id = ?', [d.id]);
                    }
                }
            }
            await recalcShipmentTotals(ship.id);
        };

        if (pathname === '/api/v1/routes' && method === 'GET') {
            if (!requireApiPermission(res, authUser, 'manage_routes')) return;
            const routes = await db.query(
                `SELECT r.*, u.name as driver_name, u.status as driver_status
                 FROM routes r
                 LEFT JOIN users u ON u.id = r.driver_id
                 WHERE r.project_id = ? AND (r.driver_id IS NULL OR u.id IS NOT NULL)
                 ORDER BY r.id DESC`,
                [activeProjectId]
            );
            return sendJson(res, { routes, project_id: activeProjectId });
        }

        if (pathname === '/api/v1/routes/dispatch' && method === 'POST') {
            if (!requireApiPermission(res, authUser, 'manage_routes')) return;
            const body = await readJsonBody(req);
            const stopIds = Array.isArray(body.stop_school_ids) ? body.stop_school_ids.map(Number).filter(Boolean) : [];
            const stopStatuses = Array.isArray(body.stop_statuses) ? body.stop_statuses : [];
            if (stopIds.length === 0) return sendJson(res, { error: 'At least one stop is required.' }, 400);

            const targetDriverId = Number(body.driver_id) || authUser.id;
            const forceReassign = Boolean(body.force_reassign);
            const assignedMap = await getActiveSchoolAssignmentsMap(activeProjectId);
            const conflicts = [];
            for (const sid of stopIds) {
                const cur = assignedMap.get(sid);
                if (cur && Number(cur.driver_id) !== targetDriverId) {
                    const sc = await db.get('SELECT school_id, school_name FROM schools WHERE id = ?', [sid]);
                    conflicts.push({
                        school_db_id: sid,
                        school_id: sc?.school_id || String(sid),
                        school_name: sc?.school_name || `School #${sid}`,
                        assigned_driver_id: cur.driver_id,
                        assigned_driver_name: cur.driver_name,
                        route_id: cur.route_id
                    });
                }
            }
            if (conflicts.length > 0 && !forceReassign) {
                const summary = conflicts.slice(0, 3).map(c => `${c.school_name} (${c.assigned_driver_name})`).join(', ');
                return sendJson(res, {
                    error: `Cannot assign schools already assigned to another driver: ${summary}. Reassign explicitly to move them.`,
                    conflicts
                }, 409);
            }
            if (conflicts.length > 0 && forceReassign) {
                const touchedDrivers = new Set();
                for (const c of conflicts) {
                    await db.run('DELETE FROM route_stops WHERE route_id = ? AND school_id = ?', [c.route_id, c.school_db_id]);
                    touchedDrivers.add(Number(c.assigned_driver_id));
                }
                for (const prevDrvId of touchedDrivers) {
                    await syncDriverActiveShipmentFromRoute(prevDrvId, activeProjectId);
                }
            }

            const now = new Date().toISOString().slice(0, 16).replace('T', ' ');
            const r = await db.run(
                `INSERT INTO routes (project_id, name, region, driver_id, truck_plate, status, total_distance_km, estimated_hours, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                [activeProjectId, body.name || `${activeProject.code} Multi-Stop Route`, body.region || 'All Regions', targetDriverId, body.truck_plate || 'Unassigned', 'Active', Number(body.total_distance_km || 0), 2.0, now]
            );
            const routeId = r.lastInsertRowid;
            for (let i = 0; i < stopIds.length; i++) {
                const st = stopStatuses[i] || (i === 0 ? 'In-Transit' : 'Pending');
                await db.run('INSERT INTO route_stops (route_id, school_id, stop_order, status) VALUES (?, ?, ?, ?)', [routeId, Number(stopIds[i]), i + 1, st]);
            }
            await syncDriverActiveShipmentFromRoute(targetDriverId, activeProjectId);
            return sendJson(res, { ok: true, route_id: routeId, project_id: activeProjectId });
        }

        // 6B. Fleet Vehicles CRUD (/api/v1/vehicles)
        if (pathname === '/api/v1/vehicles' && method === 'GET') {
            if (!requireApiPermission(res, authUser, 'manage_vehicles')) return;
            const vehicles = await db.query(
                `SELECT v.*,
                        CASE WHEN u.id IS NOT NULL THEN v.assigned_driver_id ELSE NULL END as assigned_driver_id,
                        COALESCE(u.name, 'Unassigned') as assigned_driver_name,
                        u.assigned_region as driver_region
                 FROM vehicles v
                 LEFT JOIN users u ON u.id = v.assigned_driver_id AND u.role = 'Field Driver'
                 ORDER BY v.id ASC`
            );
            return sendJson(res, { vehicles });
        }

        if (pathname === '/api/v1/vehicles' && method === 'POST') {
            if (!requireApiPermission(res, authUser, 'manage_vehicles')) return;
            const b = await readJsonBody(req);
            if (!b.truck_code || !b.plate_number || !b.truck_model) {
                return sendJson(res, { error: 'Truck code, plate number, and truck model are required.' }, 400);
            }
            let driverName = 'Unassigned';
            let driverId = b.assigned_driver_id ? Number(b.assigned_driver_id) : null;
            if (driverId) {
                const drv = await db.get('SELECT id, name FROM users WHERE id = ?', [driverId]);
                if (drv) driverName = drv.name;
            }
            try {
                const r = await db.run(
                    `INSERT INTO vehicles (truck_code, plate_number, truck_model, vehicle_type, capacity_kg, current_mileage, fuel_pct, status, assigned_driver_id, assigned_driver_name, current_lat, current_lng, current_location, speed_kmh, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                    [
                        String(b.truck_code).trim().toUpperCase(),
                        String(b.plate_number).trim().toUpperCase(),
                        String(b.truck_model).trim(),
                        b.vehicle_type || 'Wing Van',
                        Number(b.capacity_kg || 8000),
                        Number(b.current_mileage || 0),
                        Number(b.fuel_pct ?? 100),
                        b.status || 'Active',
                        driverId,
                        driverName,
                        Number(b.current_lat || 10.3157),
                        Number(b.current_lng || 123.8854),
                        b.current_location || 'GKE Cebu Central Logistics Hub',
                        0,
                        new Date().toISOString()
                    ]
                );
                if (driverId) {
                    await db.run('UPDATE users SET assigned_vehicle_id = ?, truck_plate = ? WHERE id = ?', [r.lastInsertRowid, `${String(b.plate_number).trim().toUpperCase()} (${String(b.truck_code).trim().toUpperCase()})`, driverId]);
                }
                const created = await db.get('SELECT * FROM vehicles WHERE id = ?', [r.lastInsertRowid]);
                return sendJson(res, { ok: true, vehicle: created }, 201);
            } catch (err) {
                return sendJson(res, { error: err.message }, 400);
            }
        }

        // 6C. Maintenance Logs CRUD (/api/v1/maintenance)
        const computeMaintenanceSummary = (rows = []) => ({
            total_records: rows.length,
            active_count: rows.filter(l => l.status !== 'Completed').length,
            completed_count: rows.filter(l => l.status === 'Completed').length,
            total_cost: rows.reduce((sum, l) => sum + Number(l.cost_php || 0), 0)
        });

        if (pathname === '/api/v1/maintenance' && method === 'GET') {
            if (!requireApiPermission(res, authUser, 'manage_vehicles')) return;
            const vParam = url.searchParams.get('vehicle');
            let logs;
            if (vParam) {
                logs = await db.query(
                    `SELECT m.*, v.plate_number, v.truck_model
                     FROM maintenance_logs m
                     LEFT JOIN vehicles v ON v.id = m.vehicle_id
                     WHERE m.vehicle_id = ? OR LOWER(m.truck_code) = LOWER(?)
                     ORDER BY m.id DESC`,
                    [Number(vParam) || -1, String(vParam)]
                );
            } else {
                logs = await db.query(
                    `SELECT m.*, v.plate_number, v.truck_model
                     FROM maintenance_logs m
                     LEFT JOIN vehicles v ON v.id = m.vehicle_id
                     ORDER BY m.id DESC`
                );
            }
            return sendJson(res, { logs, summary: computeMaintenanceSummary(logs) });
        }

        if (pathname === '/api/v1/maintenance' && method === 'POST') {
            if (!requireApiPermission(res, authUser, 'manage_vehicles')) return;
            const b = await readJsonBody(req);
            if (!b.vehicle_id || !b.service_type || !b.service_date) {
                return sendJson(res, { error: 'Vehicle, service type, and service date are required.' }, 400);
            }
            const veh = await db.get('SELECT * FROM vehicles WHERE id = ?', [Number(b.vehicle_id)]);
            if (!veh) return sendJson(res, { error: 'Vehicle not found.' }, 404);

            const mileageVal = Number(b.mileage_at_service ?? b.mileage ?? veh.current_mileage ?? 0);
            const costVal = Number(b.cost_php ?? b.cost ?? 0);
            const shopVal = String(b.mechanic_shop ?? b.shop_name ?? 'GKE Fleet Workshop').trim() || 'GKE Fleet Workshop';
            const statusVal = String(b.status || 'Scheduled').trim();

            const r = await db.run(
                `INSERT INTO maintenance_logs (vehicle_id, truck_code, service_type, service_date, mileage_at_service, cost_php, mechanic_shop, status, next_due_date, notes, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                [
                    veh.id,
                    veh.truck_code,
                    String(b.service_type).trim(),
                    String(b.service_date).trim(),
                    Number.isFinite(mileageVal) ? Math.max(0, Math.round(mileageVal)) : 0,
                    Number.isFinite(costVal) ? Math.max(0, costVal) : 0,
                    shopVal,
                    statusVal,
                    b.next_due_date ? String(b.next_due_date).trim() : null,
                    String(b.notes ?? '').trim(),
                    new Date().toISOString()
                ]
            );
            if (statusVal === 'In Progress') {
                await db.run("UPDATE vehicles SET status = 'In Maintenance' WHERE id = ?", [veh.id]);
            } else if (statusVal === 'Completed') {
                const svcMileage = Number.isFinite(mileageVal) ? Math.max(0, Math.round(mileageVal)) : 0;
                await db.run("UPDATE vehicles SET status = 'Active', current_mileage = CASE WHEN current_mileage > ? THEN current_mileage ELSE ? END WHERE id = ?", [svcMileage, svcMileage, veh.id]);
            }
            const created = await db.get(
                `SELECT m.*, v.plate_number, v.truck_model
                 FROM maintenance_logs m
                 LEFT JOIN vehicles v ON v.id = m.vehicle_id
                 WHERE m.id = ?`,
                [r.lastInsertRowid]
            );
            const allLogs = await db.query('SELECT status, cost_php FROM maintenance_logs');
            return sendJson(res, { ok: true, log: created, summary: computeMaintenanceSummary(allLogs) }, 201);
        }

        const maintIdMatch = pathname.match(/^\/api\/v1\/maintenance\/(\d+)$/);
        if (maintIdMatch && method === 'PUT') {
            if (!requireApiPermission(res, authUser, 'manage_vehicles')) return;
            const logId = Number(maintIdMatch[1]);
            const existing = await db.get('SELECT * FROM maintenance_logs WHERE id = ?', [logId]);
            if (!existing) return sendJson(res, { error: 'Maintenance log not found.' }, 404);

            const b = await readJsonBody(req);
            const nextVehicleId = Number(b.vehicle_id || existing.vehicle_id);
            const veh = await db.get('SELECT * FROM vehicles WHERE id = ?', [nextVehicleId]);
            if (!veh) return sendJson(res, { error: 'Selected vehicle not found.' }, 404);

            const nextServiceType = String(b.service_type ?? existing.service_type ?? '').trim();
            const nextServiceDate = String(b.service_date ?? existing.service_date ?? '').trim();
            if (!nextServiceType || !nextServiceDate) {
                return sendJson(res, { error: 'Service type and service date are required.' }, 400);
            }

            const rawMileage = b.mileage_at_service !== undefined ? b.mileage_at_service : (b.mileage !== undefined ? b.mileage : existing.mileage_at_service);
            const nextMileage = Number.isFinite(Number(rawMileage)) ? Math.max(0, Math.round(Number(rawMileage))) : 0;
            const rawCost = b.cost_php !== undefined ? b.cost_php : (b.cost !== undefined ? b.cost : existing.cost_php);
            const nextCost = Number.isFinite(Number(rawCost)) ? Math.max(0, Number(rawCost)) : 0;
            const nextShop = String(b.mechanic_shop ?? b.shop_name ?? existing.mechanic_shop ?? 'GKE Fleet Workshop').trim() || 'GKE Fleet Workshop';
            const nextStatus = String(b.status ?? existing.status ?? 'Scheduled').trim();
            const nextDueDate = b.next_due_date !== undefined
                ? (String(b.next_due_date || '').trim() || null)
                : (existing.next_due_date || null);
            const nextNotes = b.notes !== undefined ? String(b.notes ?? '').trim() : String(existing.notes ?? '');

            await db.run(
                `UPDATE maintenance_logs SET
                    vehicle_id = ?,
                    truck_code = ?,
                    service_type = ?,
                    service_date = ?,
                    mileage_at_service = ?,
                    cost_php = ?,
                    mechanic_shop = ?,
                    status = ?,
                    next_due_date = ?,
                    notes = ?
                 WHERE id = ?`,
                [
                    veh.id,
                    veh.truck_code,
                    nextServiceType,
                    nextServiceDate,
                    nextMileage,
                    nextCost,
                    nextShop,
                    nextStatus,
                    nextDueDate,
                    nextNotes,
                    logId
                ]
            );

            if (nextStatus === 'In Progress') {
                await db.run("UPDATE vehicles SET status = 'In Maintenance' WHERE id = ?", [veh.id]);
            } else if (nextStatus === 'Completed') {
                await db.run(
                    "UPDATE vehicles SET status = 'Active', current_mileage = CASE WHEN current_mileage > ? THEN current_mileage ELSE ? END WHERE id = ?",
                    [nextMileage, nextMileage, veh.id]
                );
            }

            const updated = await db.get(
                `SELECT m.*, v.plate_number, v.truck_model
                 FROM maintenance_logs m
                 LEFT JOIN vehicles v ON v.id = m.vehicle_id
                 WHERE m.id = ?`,
                [logId]
            );
            const allLogs = await db.query('SELECT status, cost_php FROM maintenance_logs');
            return sendJson(res, { ok: true, log: updated, summary: computeMaintenanceSummary(allLogs) });
        }

        if (maintIdMatch && method === 'PATCH') {
            if (!requireApiPermission(res, authUser, 'manage_vehicles')) return;
            const logId = Number(maintIdMatch[1]);
            const b = await readJsonBody(req);
            const log = await db.get('SELECT * FROM maintenance_logs WHERE id = ?', [logId]);
            if (!log) return sendJson(res, { error: 'Maintenance log not found.' }, 404);
            const nextStatus = b.status || 'Completed';
            await db.run('UPDATE maintenance_logs SET status = ? WHERE id = ?', [nextStatus, logId]);
            if (nextStatus === 'Completed') {
                await db.run("UPDATE vehicles SET status = 'Active' WHERE id = ?", [log.vehicle_id]);
            } else if (nextStatus === 'In Progress') {
                await db.run("UPDATE vehicles SET status = 'In Maintenance' WHERE id = ?", [log.vehicle_id]);
            }
            const allLogs = await db.query('SELECT status, cost_php FROM maintenance_logs');
            return sendJson(res, { ok: true, summary: computeMaintenanceSummary(allLogs) });
        }

        if (maintIdMatch && method === 'DELETE') {
            if (!requireApiPermission(res, authUser, 'manage_vehicles')) return;
            const logId = Number(maintIdMatch[1]);
            const existing = await db.get('SELECT * FROM maintenance_logs WHERE id = ?', [logId]);
            if (!existing) return sendJson(res, { error: 'Maintenance log not found.' }, 404);
            await db.run('DELETE FROM maintenance_logs WHERE id = ?', [logId]);
            const allLogs = await db.query('SELECT status, cost_php FROM maintenance_logs');
            return sendJson(res, { ok: true, deleted_id: logId, summary: computeMaintenanceSummary(allLogs) });
        }

        // 6D. Drivers CRUD & Read-Only Workload / Availability Summary + Driver-Specific School Manifest
        if (pathname === '/api/v1/drivers/workload' && method === 'GET') {
            if (!requireApiPermission(res, authUser, ['view_dashboard', 'manage_vehicles', 'manage_routes', 'manage_shipments', 'view_messages'])) return;
            const rawReg = url.searchParams.get('region') || '';
            const effReg = rawReg ? getEffectiveRegion(rawReg) : (authUser.role === 'Region Coordinator' ? getEffectiveRegion('') : null);
            const summary = await getDriverWorkloadSummary(activeProjectId, effReg);
            return sendJson(res, {
                drivers: summary.drivers,
                counts: summary.counts,
                region: effReg || 'All Regions',
                project_id: activeProjectId
            });
        }

        if (pathname === '/api/v1/drivers/backup-candidates' && method === 'GET') {
            if (!requireApiPermission(res, authUser, ['view_dashboard', 'manage_vehicles', 'manage_routes', 'manage_shipments', 'view_messages'])) return;
            let targetRegion = String(url.searchParams.get('region') || '').trim();
            let excludeDriverId = Number(url.searchParams.get('exclude_driver_id') || 0) || null;
            const delayIdParam = Number(url.searchParams.get('delay_id') || 0) || null;
            if (delayIdParam) {
                const dlRow = await db.get(
                    `SELECT fd.driver_id, s.region as school_region, sh.region as shipment_region, u.assigned_region as driver_region
                     FROM field_delays fd
                     LEFT JOIN schools s ON s.id = fd.school_id
                     LEFT JOIN shipments sh ON sh.id = fd.shipment_id
                     LEFT JOIN users u ON u.id = fd.driver_id
                     WHERE fd.id = ? AND fd.project_id = ?`,
                    [delayIdParam, activeProjectId]
                );
                if (dlRow) {
                    if (!targetRegion || targetRegion === 'All Regions') {
                        targetRegion = dlRow.school_region || dlRow.shipment_region || dlRow.driver_region || '';
                    }
                    if (!excludeDriverId && dlRow.driver_id) {
                        excludeDriverId = Number(dlRow.driver_id);
                    }
                }
            }
            const summary = await getDriverWorkloadSummary(activeProjectId, null);
            const candidates = buildBackupCandidatesList(summary.drivers, targetRegion, excludeDriverId);
            return sendJson(res, {
                region: targetRegion || 'All Regions',
                exclude_driver_id: excludeDriverId,
                same_region_count: candidates.filter(c => c.same_region).length,
                candidates,
                project_id: activeProjectId
            });
        }

        if (pathname === '/api/v1/drivers' && method === 'GET') {
            if (!requireApiPermission(res, authUser, ['manage_vehicles', 'manage_routes', 'manage_shipments'])) return;
            const [rows, workload] = await Promise.all([
                db.query(
                    `SELECT id, name, email, role, assigned_region, phone, license_no, license_expiry, years_exp, rating, total_trips, home_base, assigned_vehicle_id, truck_plate, status
                     FROM users WHERE role = 'Field Driver' ORDER BY id ASC`
                ),
                getDriverWorkloadSummary(activeProjectId, null)
            ]);
            const workloadById = new Map(workload.drivers.map(w => [Number(w.id), w]));
            const drivers = [];
            for (const d of rows) {
                const latestRoute = await db.get(
                    'SELECT id FROM routes WHERE driver_id = ? AND project_id = ? ORDER BY id DESC LIMIT 1',
                    [d.id, activeProjectId]
                ) || await db.get('SELECT id FROM routes WHERE driver_id = ? ORDER BY id DESC LIMIT 1', [d.id]);
                let stopCount = 0;
                if (latestRoute) {
                    const cRow = await db.get(
                        `SELECT COUNT(DISTINCT rs.school_id) as c
                         FROM route_stops rs
                         JOIN schools s ON s.id = rs.school_id
                         WHERE rs.route_id = ? AND s.project_id = ?`,
                        [latestRoute.id, activeProjectId]
                    );
                    stopCount = Number(cRow?.c || 0);
                }
                const wl = workloadById.get(Number(d.id));
                drivers.push({
                    ...d,
                    assigned_schools_count: stopCount,
                    completed_total: wl ? wl.completed_total : 0,
                    completed_today: wl ? wl.completed_today : 0,
                    pending_stops: wl ? wl.pending_stops : 0,
                    active_shipments: wl ? wl.active_shipments : 0,
                    workload_badge: wl ? wl.workload_badge : computeDriverWorkloadBadge(0, d.status, false)
                });
            }
            return sendJson(res, { drivers, workload_counts: workload.counts, project_id: activeProjectId });
        }

        if (pathname === '/api/v1/drivers' && method === 'POST') {
            if (!requireApiPermission(res, authUser, ['manage_vehicles', 'manage_users'])) return;
            const b = await readJsonBody(req);
            if (!b.name || !b.email || !b.password) {
                return sendJson(res, { error: 'Full name, login email, and password are required.' }, 400);
            }
            let truckPlate = b.truck_plate || '';
            let vehicleId = b.assigned_vehicle_id ? Number(b.assigned_vehicle_id) : null;
            if (vehicleId) {
                const veh = await db.get('SELECT * FROM vehicles WHERE id = ?', [vehicleId]);
                if (veh) truckPlate = `${veh.plate_number} (${veh.truck_code})`;
            }
            try {
                const r = await db.run(
                    `INSERT INTO users (name, email, password_hash, role, project_id, allowed_projects, assigned_region, phone, license_no, license_expiry, years_exp, rating, total_trips, home_base, assigned_vehicle_id, truck_plate, status, created_at)
                     VALUES (?, ?, ?, 'Field Driver', ?, 'ALL', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active', ?)`,
                    [
                        String(b.name).trim(),
                        String(b.email).trim().toLowerCase(),
                        hashPassword(b.password),
                        activeProjectId,
                        String(b.assigned_region || '').trim() || 'All Regions',
                        b.phone || '',
                        b.license_no || '',
                        b.license_expiry || '',
                        Number(b.years_exp || 3),
                        4.8,
                        0,
                        b.home_base || (String(b.assigned_region || '').trim() ? `${String(b.assigned_region).trim()} Hub` : 'GKE Central Hub'),
                        vehicleId,
                        truckPlate,
                        new Date().toISOString()
                    ]
                );
                if (vehicleId) {
                    await db.run('UPDATE vehicles SET assigned_driver_id = ?, assigned_driver_name = ? WHERE id = ?', [r.lastInsertRowid, String(b.name).trim(), vehicleId]);
                }
                const created = sanitizeUser(await db.get('SELECT * FROM users WHERE id = ?', [r.lastInsertRowid]));
                return sendJson(res, { ok: true, driver: created }, 201);
            } catch (err) {
                return sendJson(res, { error: err.message }, 400);
            }
        }

        // Helper: get or create driver's active route (aligned with active project lookup)
        const getOrCreateDriverRoute = async (driver) => {
            let route = await db.get('SELECT * FROM routes WHERE driver_id = ? AND project_id = ? ORDER BY id DESC LIMIT 1', [driver.id, activeProjectId])
                || await db.get('SELECT * FROM routes WHERE driver_id = ? ORDER BY id DESC LIMIT 1', [driver.id]);
            if (!route) {
                const now = new Date().toISOString().slice(0, 16).replace('T', ' ');
                const r = await db.run(
                    `INSERT INTO routes (project_id, name, region, driver_id, truck_plate, status, total_distance_km, estimated_hours, created_at)
                     VALUES (?, ?, ?, ?, ?, 'Active', 0, 0, ?)`,
                    [activeProjectId, `${driver.name} — ${activeProject.code} Route`, driver.assigned_region || 'All Regions', driver.id, driver.truck_plate || 'Unassigned', now]
                );
                route = await db.get('SELECT * FROM routes WHERE id = ?', [r.lastInsertRowid]);
            }
            return route;
        };

        const drvShipMatch = pathname.match(/^\/api\/v1\/drivers\/(\d+)\/shipments$/);
        if (drvShipMatch && method === 'GET') {
            const drvId = Number(drvShipMatch[1]);
            if (isDriverRole(authUser.role)) {
                if (Number(authUser.id) !== drvId) {
                    return sendJson(res, { error: 'Drivers can only view their own manifest.' }, 403);
                }
            } else if (!requireApiPermission(res, authUser, ['manage_routes', 'manage_shipments', 'manage_vehicles'])) {
                return;
            }
            const scopeProject = url.searchParams.get('project_scope') !== '0';
            const reqShipmentId = Number(url.searchParams.get('shipment_id') || 0) || null;
            const drv = sanitizeUser(await db.get('SELECT * FROM users WHERE id = ?', [drvId]));
            if (!drv) return sendJson(res, { error: 'Driver not found.' }, 404);

            const route = scopeProject
                ? await db.get('SELECT * FROM routes WHERE driver_id = ? AND project_id = ? ORDER BY id DESC LIMIT 1', [drvId, activeProjectId])
                    || await db.get('SELECT * FROM routes WHERE driver_id = ? ORDER BY id DESC LIMIT 1', [drvId])
                : await db.get('SELECT * FROM routes WHERE driver_id = ? ORDER BY id DESC LIMIT 1', [drvId]);

            const rawShipments = scopeProject
                ? await db.query(
                    `SELECT sh.*, p.code as project_code, p.name as project_name
                     FROM shipments sh
                     LEFT JOIN projects p ON p.id = sh.project_id
                     WHERE sh.project_id = ? AND (sh.driver_id = ? OR LOWER(sh.driver_name) = LOWER(?))
                     ORDER BY sh.id DESC`,
                    [activeProjectId, drvId, drv.name]
                )
                : await db.query(
                    `SELECT sh.*, p.code as project_code, p.name as project_name
                     FROM shipments sh
                     LEFT JOIN projects p ON p.id = sh.project_id
                     WHERE (sh.driver_id = ? OR LOWER(sh.driver_name) = LOWER(?))
                     ORDER BY sh.id DESC`,
                    [drvId, drv.name]
                );

            // Enrich every driver shipment with its exact own school_count & total_cartons
            const shipments = [];
            for (const sh of rawShipments) {
                const agg = await db.get(
                    `SELECT COUNT(DISTINCT d.school_id) as c,
                            COALESCE(SUM(COALESCE(NULLIF(sc.total_cartons, 0), d.total_cartons, 0)), 0) as ctns
                     FROM deliveries d
                     LEFT JOIN schools sc ON sc.id = d.school_id
                     WHERE d.shipment_id = ?`,
                    [sh.id]
                );
                const c = Number(agg?.c || 0);
                shipments.push({
                    ...sh,
                    school_count: c,
                    total_cartons: c > 0 ? Number(agg?.ctns || 0) : Number(sh.total_cartons || 0)
                });
            }

            let activeShipment = null;
            let stops = [];
            if (reqShipmentId) {
                activeShipment = shipments.find(s => Number(s.id) === reqShipmentId)
                    || await db.get(
                        `SELECT sh.*, p.code as project_code, p.name as project_name
                         FROM shipments sh
                         LEFT JOIN projects p ON p.id = sh.project_id
                         WHERE sh.id = ? ${scopeProject ? 'AND sh.project_id = ?' : ''}`,
                        scopeProject ? [reqShipmentId, activeProjectId] : [reqShipmentId]
                    );
                if (activeShipment) {
                    stops = await db.query(
                        `SELECT s.*, s.id as school_db_id, d.id as delivery_id, d.shipment_id,
                                COALESCE(d.stop_order, 1) as stop_order,
                                COALESCE(d.delivery_status, s.delivery_status, 'Pending') as stop_status,
                                COALESCE(NULLIF(s.total_cartons, 0), d.total_cartons, 0) as total_cartons,
                                p.code as project_code, p.name as project_name, p.contract_no as project_contract_no,
                                p.cargo_type as project_cargo_type, p.client_name as project_client
                         FROM deliveries d
                         JOIN schools s ON s.id = d.school_id
                         LEFT JOIN projects p ON p.id = s.project_id
                         WHERE d.shipment_id = ? ${scopeProject ? 'AND s.project_id = ?' : ''}
                         ORDER BY COALESCE(d.stop_order, 9999) ASC, d.id ASC`,
                        scopeProject ? [activeShipment.id, activeProjectId] : [activeShipment.id]
                    );
                    activeShipment = {
                        ...activeShipment,
                        school_count: stops.length,
                        total_cartons: stops.reduce((sum, st) => sum + Number(st.total_cartons || 0), 0)
                    };
                }
            }

            if (!activeShipment && route) {
                stops = await db.query(
                    `SELECT s.*, s.id as school_db_id, rs.id as route_stop_id, rs.stop_order, rs.status as stop_status,
                            p.code as project_code, p.name as project_name, p.contract_no as project_contract_no,
                            p.cargo_type as project_cargo_type, p.client_name as project_client
                     FROM route_stops rs
                     JOIN schools s ON s.id = rs.school_id
                     LEFT JOIN projects p ON p.id = s.project_id
                     WHERE rs.route_id = ? ${scopeProject ? 'AND s.project_id = ?' : ''}
                     ORDER BY rs.stop_order ASC`,
                    scopeProject ? [route.id, activeProjectId] : [route.id]
                );
            }

            const stopDelayMap = new Map();
            if (stops.length > 0) {
                const stopIds = stops.map(s => Number(s.school_db_id || s.id)).filter(Boolean);
                if (stopIds.length > 0) {
                    const ph = stopIds.map(() => '?').join(',');
                    const dRows = await db.query(
                        `SELECT fd.*, u.name as driver_name FROM field_delays fd
                         LEFT JOIN users u ON u.id = fd.driver_id
                         WHERE fd.school_id IN (${ph}) AND COALESCE(fd.status, 'Active') != 'Resolved'
                         ORDER BY fd.reported_at DESC, fd.id DESC`,
                        stopIds
                    );
                    for (const dr of dRows) {
                        const sid = Number(dr.school_id);
                        if (!stopDelayMap.has(sid)) {
                            stopDelayMap.set(sid, { ...dr, icon: getDelayCategoryIcon(dr.category) });
                        }
                    }
                }
            }
            return sendJson(res, {
                driver: drv,
                route,
                active_shipment: activeShipment,
                shipment_scope: Boolean(activeShipment),
                stops: stops.map(s => ({
                    ...enrichSchoolDynamicLots(s),
                    latest_delay: stopDelayMap.get(Number(s.school_db_id || s.id)) || null
                })),
                shipments,
                project: activeProject
            });
        }

        const drvAssignMatch = pathname.match(/^\/api\/v1\/drivers\/(\d+)\/assign-schools$/);
        if (drvAssignMatch && method === 'POST') {
            if (!requireApiPermission(res, authUser, 'manage_routes')) return;
            const drvId = Number(drvAssignMatch[1]);
            const drv = await db.get('SELECT * FROM users WHERE id = ?', [drvId]);
            if (!drv) return sendJson(res, { error: 'Driver not found.' }, 404);
            const b = await readJsonBody(req);
            const schoolIds = Array.isArray(b.school_ids) ? b.school_ids.map(Number).filter(Boolean) : [];
            if (schoolIds.length === 0) return sendJson(res, { error: 'Select at least one school.' }, 400);
            const targetShipmentId = b.shipment_id ? Number(b.shipment_id) : null;
            const forceReassign = Boolean(b.force_reassign);

            // Prevent accidental double-assignment across drivers unless explicitly reassigned
            const assignedMap = await getActiveSchoolAssignmentsMap(activeProjectId);
            const conflicts = [];
            for (const sid of schoolIds) {
                const cur = assignedMap.get(sid);
                if (cur && Number(cur.driver_id) !== drvId) {
                    const sc = await db.get('SELECT school_id, school_name FROM schools WHERE id = ?', [sid]);
                    conflicts.push({
                        school_db_id: sid,
                        school_id: sc?.school_id || String(sid),
                        school_name: sc?.school_name || `School #${sid}`,
                        assigned_driver_id: cur.driver_id,
                        assigned_driver_name: cur.driver_name,
                        route_id: cur.route_id
                    });
                }
            }
            if (conflicts.length > 0 && !forceReassign) {
                const summary = conflicts.slice(0, 3).map(c => `${c.school_name} (${c.assigned_driver_name})`).join(', ');
                return sendJson(res, {
                    error: `Already assigned to another driver: ${summary}. Enable reassignment to transfer.`,
                    conflicts
                }, 409);
            }
            if (conflicts.length > 0 && forceReassign) {
                const touchedDrivers = new Set();
                for (const c of conflicts) {
                    await db.run('DELETE FROM route_stops WHERE route_id = ? AND school_id = ?', [c.route_id, c.school_db_id]);
                    touchedDrivers.add(Number(c.assigned_driver_id));
                }
                for (const prevDrvId of touchedDrivers) {
                    await syncDriverActiveShipmentFromRoute(prevDrvId, activeProjectId);
                }
            }

            const route = await getOrCreateDriverRoute(drv);
            const existingStops = await db.query('SELECT school_id, stop_order FROM route_stops WHERE route_id = ?', [route.id]);
            const existingSet = new Set(existingStops.map(x => Number(x.school_id)));
            let nextOrder = existingStops.reduce((m, x) => Math.max(m, Number(x.stop_order || 0)), 0) + 1;
            let added = 0;

            let targetShip = null;
            let nextDelOrder = 1;
            const existingShipSchoolIds = new Set();
            if (targetShipmentId) {
                targetShip = await db.get('SELECT * FROM shipments WHERE id = ? AND project_id = ?', [targetShipmentId, activeProjectId]);
                if (!targetShip) return sendJson(res, { error: 'Target shipment not found in active project.' }, 404);
                const curDels = await db.query('SELECT school_id, stop_order FROM deliveries WHERE shipment_id = ?', [targetShip.id]);
                for (const cd of curDels) {
                    existingShipSchoolIds.add(Number(cd.school_id));
                    nextDelOrder = Math.max(nextDelOrder, Number(cd.stop_order || 0) + 1);
                }
            }

            for (const sid of schoolIds) {
                const sc = await db.get('SELECT * FROM schools WHERE id = ? AND project_id = ?', [sid, activeProjectId]);
                if (!sc) continue;
                const st = ['Done', 'Delivered', 'Completed'].includes(sc.delivery_status) ? 'Done' : (sc.delivery_status || 'Pending');

                // Always keep driver's active route_stops in sync so Driver PWA receives the stop
                if (!existingSet.has(sid)) {
                    await db.run('INSERT INTO route_stops (route_id, school_id, stop_order, status) VALUES (?, ?, ?, ?)', [route.id, sid, nextOrder++, st]);
                    existingSet.add(sid);
                    if (!targetShip) added++;
                }

                // When scoped to a specific shipment, add directly to that shipment's deliveries
                if (targetShip && !existingShipSchoolIds.has(sid)) {
                    await db.run(
                        `INSERT INTO deliveries (project_id, shipment_id, driver_id, school_id, stop_order, cargo_description, delivery_status, recipient_name, recipient_designation, recipient_contact, total_cartons, status_details)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Assigned via Shipment Manifest')`,
                        [
                            sc.project_id || activeProjectId,
                            targetShip.id,
                            drv.id,
                            sc.id,
                            nextDelOrder++,
                            `${sc.assigned_lots_label || sc.lot_no || activeProject.cargo_type || 'Cargo'} (${Number(sc.total_cartons || 0)} ctns)`,
                            st === 'Done' ? 'Delivered' : st,
                            sc.contact_person || 'Property Custodian',
                            sc.contact_position || 'Property Custodian',
                            sc.contact_number || '',
                            Number(sc.total_cartons || 0)
                        ]
                    );
                    existingShipSchoolIds.add(sid);
                    added++;
                }
            }

            if (targetShip) {
                await recalcShipmentTotals(targetShip.id);
            } else {
                await syncDriverActiveShipmentFromRoute(drv.id, activeProjectId);
            }
            return sendJson(res, { ok: true, route_id: route.id, shipment_id: targetShip?.id || null, added });
        }

        const drvStopStatusMatch = pathname.match(/^\/api\/v1\/drivers\/(\d+)\/stops\/(\d+)\/status$/);
        if (drvStopStatusMatch && method === 'PATCH') {
            if (!requireApiPermission(res, authUser, 'manage_routes')) return;
            const drvId = Number(drvStopStatusMatch[1]);
            const schoolDbId = Number(drvStopStatusMatch[2]);
            const sc = await db.get('SELECT id FROM schools WHERE id = ? AND project_id = ?', [schoolDbId, activeProjectId]);
            if (!sc) return sendJson(res, { error: 'School not found in active project.' }, 404);
            const b = await readJsonBody(req);
            const newStatus = String(b.status || 'Pending');
            const targetShipmentId = b.shipment_id ? Number(b.shipment_id) : null;
            const route = await db.get('SELECT * FROM routes WHERE driver_id = ? AND project_id = ? ORDER BY id DESC LIMIT 1', [drvId, activeProjectId])
                || await db.get('SELECT * FROM routes WHERE driver_id = ? ORDER BY id DESC LIMIT 1', [drvId]);
            if (route) {
                await db.run('UPDATE route_stops SET status = ? WHERE route_id = ? AND school_id = ?', [newStatus, route.id, schoolDbId]);
            }
            const today = new Date().toISOString().slice(0, 10);
            await db.run(
                `UPDATE schools SET delivery_status = ?, date_received = CASE WHEN ? = 'Done' THEN COALESCE(NULLIF(date_received,''), ?) ELSE date_received END WHERE id = ? AND project_id = ?`,
                [newStatus, newStatus, today, schoolDbId, activeProjectId]
            );
            const delStatus = newStatus === 'Done' ? 'Delivered' : newStatus;
            if (targetShipmentId) {
                await db.run('UPDATE deliveries SET delivery_status = ? WHERE shipment_id = ? AND school_id = ?', [delStatus, targetShipmentId, schoolDbId]);
            } else {
                await db.run('UPDATE deliveries SET delivery_status = ? WHERE school_id = ? AND project_id = ?', [delStatus, schoolDbId, activeProjectId]);
            }
            return sendJson(res, { ok: true, status: newStatus });
        }

        const drvStopDelMatch = pathname.match(/^\/api\/v1\/drivers\/(\d+)\/stops\/(\d+)$/);
        if (drvStopDelMatch && method === 'DELETE') {
            if (!requireApiPermission(res, authUser, 'manage_routes')) return;
            const drvId = Number(drvStopDelMatch[1]);
            const schoolDbId = Number(drvStopDelMatch[2]);
            const targetShipmentId = Number(url.searchParams.get('shipment_id') || 0) || null;
            const sc = await db.get('SELECT id FROM schools WHERE id = ? AND project_id = ?', [schoolDbId, activeProjectId]);
            if (!sc) return sendJson(res, { error: 'School not found in active project.' }, 404);
            const route = await db.get('SELECT * FROM routes WHERE driver_id = ? AND project_id = ? ORDER BY id DESC LIMIT 1', [drvId, activeProjectId])
                || await db.get('SELECT * FROM routes WHERE driver_id = ? ORDER BY id DESC LIMIT 1', [drvId]);

            if (targetShipmentId) {
                // Remove from this specific shipment's deliveries and recalculate its exact total cartons
                await db.run('DELETE FROM deliveries WHERE shipment_id = ? AND school_id = ?', [targetShipmentId, schoolDbId]);
                await recalcShipmentTotals(targetShipmentId);
                // Remove from driver's route_stops only if no other shipment for this driver still includes this school
                const otherRef = await db.get(
                    `SELECT COUNT(*) as c FROM deliveries d
                     JOIN shipments sh ON sh.id = d.shipment_id
                     WHERE sh.project_id = ? AND sh.driver_id = ? AND d.school_id = ?`,
                    [activeProjectId, drvId, schoolDbId]
                );
                if (route && Number(otherRef?.c || 0) === 0) {
                    await db.run('DELETE FROM route_stops WHERE route_id = ? AND school_id = ?', [route.id, schoolDbId]);
                }
            } else if (route) {
                await db.run('DELETE FROM route_stops WHERE route_id = ? AND school_id = ?', [route.id, schoolDbId]);
                await syncDriverActiveShipmentFromRoute(drvId, activeProjectId);
            }
            return sendJson(res, { ok: true });
        }

        // 6E. Shipments CRUD (/api/v1/shipments — Scoped to Active Project & Accurate Per-Shipment Counts)
        if (pathname === '/api/v1/shipments' && method === 'GET') {
            if (!requireApiPermission(res, authUser, 'manage_shipments')) return;
            const driverIdParam = url.searchParams.get('driver_id');
            let rows;
            if (driverIdParam) {
                const drv = await db.get('SELECT id, name FROM users WHERE id = ?', [Number(driverIdParam)]);
                rows = await db.query(
                    `SELECT sh.*, p.code as project_code, p.name as project_name,
                            u.id as live_driver_id, u.name as live_driver_name, u.truck_plate as live_driver_plate,
                            v.plate_number as live_veh_plate, v.truck_code as live_veh_code
                     FROM shipments sh
                     LEFT JOIN projects p ON p.id = sh.project_id
                     LEFT JOIN users u ON u.id = sh.driver_id
                     LEFT JOIN vehicles v ON v.id = sh.vehicle_id
                     WHERE sh.project_id = ? AND (sh.driver_id = ? OR LOWER(sh.driver_name) = LOWER(?))
                     ORDER BY sh.id DESC`,
                    [activeProjectId, Number(driverIdParam), drv?.name || '']
                );
            } else {
                rows = await db.query(
                    `SELECT sh.*, p.code as project_code, p.name as project_name,
                            u.id as live_driver_id, u.name as live_driver_name, u.truck_plate as live_driver_plate,
                            v.plate_number as live_veh_plate, v.truck_code as live_veh_code
                     FROM shipments sh
                     LEFT JOIN projects p ON p.id = sh.project_id
                     LEFT JOIN users u ON u.id = sh.driver_id
                     LEFT JOIN vehicles v ON v.id = sh.vehicle_id
                     WHERE sh.project_id = ?
                     ORDER BY sh.id DESC`,
                    [activeProjectId]
                );
            }
            // Count how many shipments each driver has in this project (for legacy 0-delivery fallback only)
            const driverShipCount = new Map();
            for (const s of rows) {
                if (s.live_driver_id) {
                    const did = Number(s.live_driver_id);
                    driverShipCount.set(did, (driverShipCount.get(did) || 0) + 1);
                }
            }
            const shipments = [];
            for (const s of rows) {
                const resolvedDriverId = s.live_driver_id ? Number(s.live_driver_id) : null;
                const resolvedDriverName = s.live_driver_name || 'Unassigned';
                const resolvedVehiclePlate = s.live_veh_plate
                    ? `${s.live_veh_plate} (${s.live_veh_code})`
                    : (s.live_driver_plate || s.vehicle_plate || 'Unassigned');

                // Always compute each shipment's own exact school_count, total_cartons & delivery/paper turnover summary
                const cnt = await db.get(
                    `SELECT COUNT(DISTINCT d.school_id) as c,
                            SUM(CASE WHEN d.delivery_status IN ('Done','Delivered','Completed') OR sc.delivery_status IN ('Done','Delivered','Completed') THEN 1 ELSE 0 END) as done_cnt,
                            SUM(CASE WHEN COALESCE(d.paper_turnover_status, 'Pending Hardcopy') = 'Received by Coordinator' THEN 1 ELSE 0 END) as papers_received_cnt,
                            MAX(CASE WHEN d.delivered_at IS NOT NULL AND d.delivered_at != '' THEN d.delivered_at ELSE NULL END) as latest_delivered_at,
                            MAX(d.paper_turnover_date) as latest_paper_turnover_date,
                            COALESCE(SUM(COALESCE(NULLIF(sc.total_cartons, 0), d.total_cartons, 0)), 0) as ctns
                     FROM deliveries d
                     LEFT JOIN schools sc ON sc.id = d.school_id
                     WHERE d.shipment_id = ?`,
                    [s.id]
                );
                let schoolCount = Number(cnt?.c || 0);
                let totalCartons = schoolCount > 0 ? Number(cnt?.ctns || 0) : 0;
                const completedStopsCount = Number(cnt?.done_cnt || 0);
                const papersReceivedCount = Number(cnt?.papers_received_cnt || 0);

                // Legacy fallback ONLY if this shipment has 0 linked deliveries AND is the driver's sole shipment
                if (schoolCount === 0 && resolvedDriverId && driverShipCount.get(resolvedDriverId) === 1) {
                    const latestRoute = await db.get(
                        'SELECT id FROM routes WHERE driver_id = ? AND project_id = ? ORDER BY id DESC LIMIT 1',
                        [resolvedDriverId, activeProjectId]
                    ) || await db.get('SELECT id FROM routes WHERE driver_id = ? ORDER BY id DESC LIMIT 1', [resolvedDriverId]);
                    if (latestRoute) {
                        const rAgg = await db.get(
                            `SELECT COUNT(DISTINCT rs.school_id) as c, COALESCE(SUM(COALESCE(sc.total_cartons, 0)), 0) as ctns
                             FROM route_stops rs
                             JOIN schools sc ON sc.id = rs.school_id
                             WHERE rs.route_id = ? AND sc.project_id = ?`,
                            [latestRoute.id, activeProjectId]
                        );
                        if (Number(rAgg?.c || 0) > 0) {
                            schoolCount = Number(rAgg.c);
                            totalCartons = Number(rAgg.ctns || 0);
                        }
                    }
                }
                if (schoolCount === 0 && totalCartons === 0) {
                    totalCartons = Number(s.total_cartons || 0);
                }

                const delayRows = await db.query(
                    `SELECT fd.*, sc.school_id as school_dep_id, sc.school_name,
                            u.name as driver_name, bu.name as backup_driver_name
                     FROM field_delays fd
                     LEFT JOIN schools sc ON sc.id = fd.school_id
                     LEFT JOIN users u ON u.id = fd.driver_id
                     LEFT JOIN users bu ON bu.id = fd.backup_driver_id
                     WHERE fd.project_id = ? AND COALESCE(fd.status, 'Active') != 'Resolved'
                       AND (fd.shipment_id = ? OR (fd.shipment_id IS NULL AND fd.driver_id = ?))
                     ORDER BY fd.reported_at DESC, fd.id DESC`,
                    [activeProjectId, s.id, Number(resolvedDriverId || 0)]
                );
                const latestDelay = delayRows[0]
                    ? {
                        ...delayRows[0],
                        resolution_status: normalizeResolutionStatus(delayRows[0].resolution_status, delayRows[0].status === 'Resolved' ? 'Resolved' : 'Open'),
                        backup_driver_id: delayRows[0].backup_driver_id ? Number(delayRows[0].backup_driver_id) : null,
                        backup_driver_name: delayRows[0].backup_driver_name || '',
                        resolution_note: delayRows[0].resolution_note || delayRows[0].resolution_notes || '',
                        school_code: delayRows[0].school_code || delayRows[0].school_dep_id || '',
                        icon: getDelayCategoryIcon(delayRows[0].category)
                    }
                    : null;
                const resolvedDeliveredAt = formatTimestampIso(s.delivered_at || cnt?.latest_delivered_at || null);
                const resolvedPaperDate = formatTimestampIso(s.paper_turnover_date || cnt?.latest_paper_turnover_date || null);
                const resolvedPaperStatus = s.paper_turnover_status === 'Received by Coordinator' || (completedStopsCount > 0 && papersReceivedCount >= completedStopsCount)
                    ? 'Received by Coordinator'
                    : normalizePaperTurnoverStatus(s.paper_turnover_status, 'Pending Hardcopy');
                shipments.push({
                    ...s,
                    quotation_date: formatDateOnly(s.quotation_date),
                    transaction_date: formatDateOnly(s.transaction_date),
                    target_completion_date: formatDateOnly(s.target_completion_date),
                    delivered_at: resolvedDeliveredAt,
                    paper_turnover_date: resolvedPaperDate,
                    paper_turnover_status: resolvedPaperStatus,
                    completed_stops_count: completedStopsCount,
                    papers_received_count: papersReceivedCount,
                    driver_id: resolvedDriverId,
                    driver_name: resolvedDriverName,
                    vehicle_plate: resolvedVehiclePlate,
                    school_count: schoolCount,
                    total_cartons: totalCartons,
                    latest_delay: latestDelay,
                    delay_count: delayRows.length
                });
            }
            return sendJson(res, { shipments, project: activeProject });
        }

        if (pathname === '/api/v1/shipments' && method === 'POST') {
            if (!requireApiPermission(res, authUser, 'manage_shipments')) return;
            const b = await readJsonBody(req);
            if (!b.tracking_number || !b.driver_id) {
                return sendJson(res, { error: 'Tracking number and Driver are required.' }, 400);
            }
            const drv = await db.get('SELECT * FROM users WHERE id = ?', [Number(b.driver_id)]);
            if (!drv) return sendJson(res, { error: 'Selected driver not found.' }, 404);
            let veh = null;
            if (b.vehicle_id) {
                veh = await db.get('SELECT * FROM vehicles WHERE id = ?', [Number(b.vehicle_id)]);
            }
            if (!veh && drv.assigned_vehicle_id) {
                veh = await db.get('SELECT * FROM vehicles WHERE id = ?', [Number(drv.assigned_vehicle_id)]);
            }
            if (!veh) {
                veh = await db.get('SELECT * FROM vehicles WHERE assigned_driver_id = ? ORDER BY id ASC LIMIT 1', [drv.id]);
            }
            const resolvedVehId = veh ? veh.id : null;
            const resolvedVehPlate = veh ? `${veh.plate_number} (${veh.truck_code})` : (drv.truck_plate || 'Unassigned');

            const schoolIds = Array.isArray(b.school_ids) ? b.school_ids.map(Number).filter(Boolean) : [];
            let totalCtns = 0;
            const schoolsList = [];
            for (const sid of schoolIds) {
                const sc = await db.get('SELECT * FROM schools WHERE id = ? AND project_id = ?', [sid, activeProjectId]);
                if (sc) {
                    schoolsList.push(sc);
                    totalCtns += Number(sc.total_cartons || 0);
                }
            }

            try {
                const quotationDate = formatDateOnly(b.quotation_date);
                const transactionDate = formatDateOnly(b.transaction_date);
                const targetCompletionDate = formatDateOnly(b.target_completion_date);
                const ins = await db.run(
                    `INSERT INTO shipments (project_id, tracking_number, batch_number, contract_no, lot_no, supplier_consignor, driver_id, driver_name, vehicle_id, vehicle_plate, region, origin_hub, status, dispatch_date, estimated_completion, quotation_date, transaction_date, target_completion_date, total_cartons, remarks)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'In-Transit', ?, ?, ?, ?, ?, ?, ?)`,
                    [
                        activeProjectId,
                        String(b.tracking_number).trim(),
                        String(b.batch_number || `${activeProject.code}-BATCH-NEW`).trim(),
                        b.contract_no || activeProject.contract_no || 'GKE-CONTRACT',
                        b.lot_no || activeProject.cargo_type || 'Contract Cargo',
                        b.supplier_consignor || activeProject.client_name || "METRO MOBILIA CORPORATION'S",
                        drv.id,
                        drv.name,
                        resolvedVehId,
                        resolvedVehPlate,
                        b.region || drv.assigned_region || 'All Regions',
                        b.origin_hub || 'GKE Cebu Central Logistics Hub',
                        b.dispatch_date || new Date().toISOString().slice(0, 10),
                        b.estimated_completion || new Date(Date.now() + 2 * 86400000).toISOString().slice(0, 10),
                        quotationDate,
                        transactionDate,
                        targetCompletionDate,
                        totalCtns,
                        b.remarks || `${schoolsList.length} ${activeProject.code} school(s) assigned`
                    ]
                );
                const shipId = ins.lastInsertRowid;

                // Link target schools into deliveries and driver's route
                if (schoolsList.length > 0) {
                    const route = await getOrCreateDriverRoute(drv);
                    const existingStops = await db.query('SELECT school_id, stop_order FROM route_stops WHERE route_id = ?', [route.id]);
                    const existingSet = new Set(existingStops.map(x => Number(x.school_id)));
                    let nextOrder = existingStops.reduce((m, x) => Math.max(m, Number(x.stop_order || 0)), 0) + 1;

                    for (let i = 0; i < schoolsList.length; i++) {
                        const sc = schoolsList[i];
                        await db.run(
                            `INSERT INTO deliveries (project_id, shipment_id, driver_id, school_id, stop_order, cargo_description, delivery_status, recipient_name, recipient_designation, recipient_contact, total_cartons, status_details)
                             VALUES (?, ?, ?, ?, ?, ?, 'In-Transit', ?, ?, ?, ?, 'Assigned via New Shipment')`,
                            [sc.project_id || activeProjectId, shipId, drv.id, sc.id, i + 1, `${sc.assigned_lots_label || sc.lot_no || activeProject.cargo_type || 'Cargo'} (${Number(sc.total_cartons || 0)} ctns)`, sc.contact_person || 'Property Custodian', sc.contact_position || 'Property Custodian', sc.contact_number || '', Number(sc.total_cartons || 0)]
                        );
                        if (!existingSet.has(sc.id)) {
                            await db.run('INSERT INTO route_stops (route_id, school_id, stop_order, status) VALUES (?, ?, ?, ?)', [route.id, sc.id, nextOrder++, i === 0 ? 'In-Transit' : 'Pending']);
                        }
                    }
                }
                const created = await db.get('SELECT * FROM shipments WHERE id = ?', [shipId]);
                return sendJson(res, {
                    ok: true,
                    shipment: created ? {
                        ...created,
                        quotation_date: formatDateOnly(created.quotation_date),
                        transaction_date: formatDateOnly(created.transaction_date),
                        target_completion_date: formatDateOnly(created.target_completion_date)
                    } : null
                }, 201);
            } catch (err) {
                return sendJson(res, { error: err.message }, 400);
            }
        }

        const shipmentUpdateMatch = pathname.match(/^\/api\/v1\/shipments\/(\d+)$/);
        if (shipmentUpdateMatch && (method === 'PATCH' || method === 'PUT')) {
            if (!requireApiPermission(res, authUser, 'manage_shipments')) return;
            const shipId = Number(shipmentUpdateMatch[1]);
            const existing = await db.get('SELECT * FROM shipments WHERE id = ? AND project_id = ?', [shipId, activeProjectId]);
            if (!existing) return sendJson(res, { error: 'Shipment not found in active project.' }, 404);
            try {
                const b = await readJsonBody(req);
                const hasField = (k) => Object.prototype.hasOwnProperty.call(b, k);
                const nextDispatch = hasField('dispatch_date') && String(b.dispatch_date || '').trim()
                    ? String(b.dispatch_date).trim()
                    : existing.dispatch_date;
                const nextEta = hasField('estimated_completion') && String(b.estimated_completion || '').trim()
                    ? String(b.estimated_completion).trim()
                    : existing.estimated_completion;
                const nextQuotation = hasField('quotation_date') ? formatDateOnly(b.quotation_date) : formatDateOnly(existing.quotation_date);
                const nextTransaction = hasField('transaction_date') ? formatDateOnly(b.transaction_date) : formatDateOnly(existing.transaction_date);
                const nextTargetComp = hasField('target_completion_date') ? formatDateOnly(b.target_completion_date) : formatDateOnly(existing.target_completion_date);
                const nextOrigin = hasField('origin_hub') && String(b.origin_hub || '').trim() ? String(b.origin_hub).trim() : existing.origin_hub;
                const nextContractNo = hasField('contract_no') ? String(b.contract_no || '').trim() : existing.contract_no;
                const nextLotNo = hasField('lot_no') ? String(b.lot_no || '').trim() : existing.lot_no;
                const nextStatus = hasField('status') && String(b.status || '').trim() ? String(b.status).trim() : existing.status;
                const nextRemarks = hasField('remarks') ? String(b.remarks || '').trim() : existing.remarks;

                await db.run(
                    `UPDATE shipments
                     SET dispatch_date = ?, estimated_completion = ?, quotation_date = ?, transaction_date = ?, target_completion_date = ?,
                         origin_hub = ?, contract_no = ?, lot_no = ?, status = ?, remarks = ?
                     WHERE id = ? AND project_id = ?`,
                    [nextDispatch, nextEta, nextQuotation, nextTransaction, nextTargetComp, nextOrigin, nextContractNo, nextLotNo, nextStatus, nextRemarks, shipId, activeProjectId]
                );
                const updated = await db.get('SELECT * FROM shipments WHERE id = ?', [shipId]);
                return sendJson(res, {
                    ok: true,
                    shipment: updated ? {
                        ...updated,
                        quotation_date: formatDateOnly(updated.quotation_date),
                        transaction_date: formatDateOnly(updated.transaction_date),
                        target_completion_date: formatDateOnly(updated.target_completion_date)
                    } : null
                });
            } catch (err) {
                return sendJson(res, { error: err?.message || 'Failed to update shipment.' }, 400);
            }
        }

        const shipmentPaperMatch = pathname.match(/^\/api\/v1\/shipments\/(\d+)\/paper-turnover$/);
        if (shipmentPaperMatch && (method === 'PATCH' || method === 'POST')) {
            if (isDriverRole(authUser.role)) return sendJson(res, { error: 'Forbidden' }, 403);
            if (!requireApiPermission(res, authUser, ['manage_shipments', 'view_pod_audit'])) return;
            const shipId = Number(shipmentPaperMatch[1]);
            const existing = await db.get('SELECT * FROM shipments WHERE id = ? AND project_id = ?', [shipId, activeProjectId]);
            if (!existing) return sendJson(res, { error: 'Shipment not found in active project.' }, 404);
            const b = await readJsonBody(req).catch(() => ({}));
            const nextStatus = normalizePaperTurnoverStatus(b.paper_turnover_status, 'Received by Coordinator');
            const nowIso = new Date().toISOString();
            const nextDate = nextStatus === 'Received by Coordinator'
                ? (formatTimestampIso(b.paper_turnover_date) || nowIso)
                : null;
            await db.run(
                `UPDATE shipments SET paper_turnover_status = ?, paper_turnover_date = ? WHERE id = ? AND project_id = ?`,
                [nextStatus, nextDate, shipId, activeProjectId]
            );
            await db.run(
                `UPDATE deliveries SET paper_turnover_status = ?, paper_turnover_date = ?, updated_at = ?
                 WHERE shipment_id = ? AND delivery_status IN ('Done','Delivered','Completed')`,
                [nextStatus, nextDate, nowIso, shipId]
            );
            return sendJson(res, {
                ok: true,
                shipment_id: shipId,
                paper_turnover_status: nextStatus,
                paper_turnover_date: nextDate
            });
        }

        const deliveryPaperMatch = pathname.match(/^\/api\/v1\/deliveries\/(\d+)\/paper-turnover$/);
        if (deliveryPaperMatch && (method === 'PATCH' || method === 'POST')) {
            if (isDriverRole(authUser.role)) return sendJson(res, { error: 'Forbidden' }, 403);
            if (!requireApiPermission(res, authUser, ['view_pod_audit', 'manage_shipments', 'manage_routes'])) return;
            const delId = Number(deliveryPaperMatch[1]);
            const existing = await db.get(
                `SELECT d.*, s.project_id as school_project_id
                 FROM deliveries d
                 LEFT JOIN schools s ON s.id = d.school_id
                 WHERE d.id = ?`,
                [delId]
            );
            if (!existing) return sendJson(res, { error: 'Delivery record not found.' }, 404);
            const delProjId = Number(existing.school_project_id || existing.project_id || activeProjectId);
            if (!userCanAccessProject(authUser, delProjId)) {
                return sendJson(res, { error: 'Access denied for this project.' }, 403);
            }
            const b = await readJsonBody(req).catch(() => ({}));
            const nextStatus = normalizePaperTurnoverStatus(b.paper_turnover_status, 'Received by Coordinator');
            const nowIso = new Date().toISOString();
            const nextDate = nextStatus === 'Received by Coordinator'
                ? (formatTimestampIso(b.paper_turnover_date) || nowIso)
                : null;
            await db.run(
                `UPDATE deliveries SET paper_turnover_status = ?, paper_turnover_date = ?, updated_at = ? WHERE id = ?`,
                [nextStatus, nextDate, nowIso, delId]
            );
            if (existing.shipment_id) {
                const pendingCnt = Number((await db.get(
                    `SELECT COUNT(*) as c FROM deliveries
                     WHERE shipment_id = ? AND delivery_status IN ('Done','Delivered','Completed')
                       AND COALESCE(paper_turnover_status, 'Pending Hardcopy') != 'Received by Coordinator'`,
                    [existing.shipment_id]
                ))?.c || 0);
                if (nextStatus === 'Received by Coordinator' && pendingCnt === 0) {
                    await db.run(
                        `UPDATE shipments SET paper_turnover_status = 'Received by Coordinator', paper_turnover_date = ? WHERE id = ?`,
                        [nextDate, existing.shipment_id]
                    );
                } else if (nextStatus === 'Pending Hardcopy') {
                    await db.run(
                        `UPDATE shipments SET paper_turnover_status = 'Pending Hardcopy' WHERE id = ?`,
                        [existing.shipment_id]
                    );
                }
            }
            if (nextStatus === 'Received by Coordinator') {
                try {
                    await db.run(
                        `UPDATE iar_documents
                         SET status = CASE WHEN status = 'Signed at School' THEN 'Received by Coordinator' ELSE status END,
                             current_holder_name = ?,
                             remarks = CASE WHEN COALESCE(remarks, '') = '' THEN ? ELSE remarks || ' | ' || ? END
                         WHERE delivery_id = ?`,
                        [
                            `${authUser.name} (${authUser.role})`,
                            `[${nowIso.slice(0, 16).replace('T', ' ')}] Physical IAR papers turned over to ${authUser.name}`,
                            `[${nowIso.slice(0, 16).replace('T', ' ')}] Physical IAR papers turned over to ${authUser.name}`,
                            delId
                        ]
                    );
                } catch (_) {}
            }
            return sendJson(res, {
                ok: true,
                delivery_id: delId,
                paper_turnover_status: nextStatus,
                paper_turnover_date: nextDate
            });
        }

        const schoolPaperMatch = pathname.match(/^\/api\/v1\/schools\/(\d+)\/paper-turnover$/);
        if (schoolPaperMatch && (method === 'PATCH' || method === 'POST')) {
            if (isDriverRole(authUser.role)) return sendJson(res, { error: 'Forbidden' }, 403);
            if (!requireApiPermission(res, authUser, ['view_pod_audit', 'manage_shipments', 'manage_routes'])) return;
            const schoolDbId = Number(schoolPaperMatch[1]);
            const sc = await db.get('SELECT * FROM schools WHERE id = ? AND project_id = ?', [schoolDbId, activeProjectId]);
            if (!sc) return sendJson(res, { error: 'School not found in active project.' }, 404);
            const b = await readJsonBody(req).catch(() => ({}));
            const nextStatus = normalizePaperTurnoverStatus(b.paper_turnover_status, 'Received by Coordinator');
            const nowIso = new Date().toISOString();
            const nextDate = nextStatus === 'Received by Coordinator'
                ? (formatTimestampIso(b.paper_turnover_date) || nowIso)
                : null;
            let del = await db.get(
                `SELECT * FROM deliveries WHERE school_id = ?
                 ORDER BY CASE WHEN EXISTS (SELECT 1 FROM pod_photos p WHERE p.delivery_id = deliveries.id) THEN 0 ELSE 1 END ASC, id DESC LIMIT 1`,
                [sc.id]
            );
            if (!del) {
                const delIns = await db.run(
                    `INSERT INTO deliveries (project_id, school_id, stop_order, cargo_description, delivery_status, delivered_at, paper_turnover_date, paper_turnover_status, updated_at, recipient_name, recipient_designation, recipient_contact, total_cartons, status_details)
                     VALUES (?, ?, 1, ?, 'Delivered', ?, ?, ?, ?, ?, ?, ?, ?, 'Physical papers logged by coordinator')`,
                    [
                        sc.project_id || activeProjectId,
                        sc.id,
                        `${sc.assigned_lots_label || sc.lot_no || 'Cargo'} (${Number(sc.total_cartons || 0)} ctns)`,
                        formatTimestampIso(sc.date_received) || nowIso,
                        nextDate,
                        nextStatus,
                        nowIso,
                        sc.received_by || sc.contact_person || 'Property Custodian',
                        sc.received_position || sc.contact_position || 'Property Custodian',
                        sc.received_contact || sc.contact_number || '',
                        Number(sc.total_cartons || 0)
                    ]
                );
                del = { id: delIns.lastInsertRowid };
            } else {
                await db.run(
                    `UPDATE deliveries SET paper_turnover_status = ?, paper_turnover_date = ?, updated_at = ? WHERE id = ?`,
                    [nextStatus, nextDate, nowIso, del.id]
                );
            }
            return sendJson(res, {
                ok: true,
                school_id: sc.id,
                delivery_id: Number(del.id),
                paper_turnover_status: nextStatus,
                paper_turnover_date: nextDate
            });
        }

        // 7. Live Synced Chat Messages (Scoped strictly by activeProjectId)
        if (pathname === '/api/v1/messages' && method === 'GET') {
            if (!requireApiPermission(res, authUser, 'view_messages')) return;
            const messages = await db.query(
                'SELECT * FROM messages WHERE project_id = ? ORDER BY id ASC LIMIT 100',
                [activeProjectId]
            );
            return sendJson(res, { messages, project_id: activeProjectId });
        }

        if (pathname === '/api/v1/messages' && method === 'POST') {
            if (!requireApiPermission(res, authUser, 'view_messages')) return;
            const body = await readJsonBody(req);
            const text = String(body.message || '').trim();
            if (!text) return sendJson(res, { error: 'Message text required' }, 400);
            const now = new Date().toISOString().slice(0, 16).replace('T', ' ');
            const senderType = isDriverRole(authUser.role) ? 'driver' : (body.sender_type === 'driver' ? 'driver' : 'coordinator');
            const r = await db.run(
                `INSERT INTO messages (project_id, sender_type, sender_name, sender_role, driver_id, school_id, region, message, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                [activeProjectId, senderType, authUser.name, authUser.role, authUser.id, body.school_id || null, body.region || authUser.assigned_region || 'All Regions', text, now]
            );
            const inserted = await db.get('SELECT * FROM messages WHERE id = ?', [r.lastInsertRowid]);
            return sendJson(res, { ok: true, message: inserted }, 201);
        }

        // 8. Driver PWA Stop Completion & Receiver Info + Photo Upload Sync (Serialized per-school for double-submit idempotency + SHA-256 / Geofence / Time-Drift verification)
        if (pathname === '/api/v1/driver/sync' && method === 'POST') {
            const body = await readJsonBody(req);
            const rawSchoolCode = String(body.school_id || '').trim();
            const bodyProjectId = Number(body.project_id || 0) || null;
            let school = null;
            if (body.school_db_id && Number(body.school_db_id) > 0) {
                school = await db.get('SELECT * FROM schools WHERE id = ?', [Number(body.school_db_id)]);
            }
            if (!school && rawSchoolCode && bodyProjectId) {
                school = await db.get('SELECT * FROM schools WHERE project_id = ? AND school_id = ?', [bodyProjectId, rawSchoolCode]);
            }
            if (!school && rawSchoolCode) {
                school = await db.get('SELECT * FROM schools WHERE project_id = ? AND school_id = ?', [activeProjectId, rawSchoolCode]);
            }
            if (!school && rawSchoolCode) {
                school = await db.get('SELECT * FROM schools WHERE school_id = ? ORDER BY id DESC LIMIT 1', [rawSchoolCode]);
            }
            if (!school) return sendJson(res, { error: 'School not found' }, 404);

            const schoolProjectId = Number(school.project_id || bodyProjectId || activeProjectId || 1);
            if (!userCanAccessProject(authUser, schoolProjectId)) {
                return sendJson(res, { error: 'Access denied for this contract workspace.' }, 403);
            }

            const lockKey = `${schoolProjectId}:${school.id}`;
            const prevLock = driverSyncLocks.get(lockKey) || Promise.resolve();
            let releaseLock;
            const curLock = new Promise((r) => { releaseLock = r; });
            driverSyncLocks.set(lockKey, prevLock.then(() => curLock));
            await prevLock;

            try {
            const serverNowMs = Date.now();
            const nowIso = new Date(serverNowMs).toISOString();
            const now = nowIso.slice(0, 16).replace('T', ' ');
            const dateReceived = String(body.date_received || school.date_received || nowIso.slice(0, 10));
            const recName = String(body.receiver_name || body.recipient_name || school.received_by || school.contact_person || 'Property Custodian').trim();
            const recPos = String(body.receiver_designation || body.recipient_designation || body.receiver_position || school.received_position || school.contact_position || 'Property Custodian').trim();
            const recPhone = String(body.receiver_mobile || body.recipient_contact || body.receiver_contact || school.received_contact || school.contact_number || '').trim();
            const rawSig = String(body.receiver_signature || body.signature_data || '').trim();
            let normalizedSignature = null;
            if (rawSig && rawSig.startsWith('data:image/')) {
                const parsedSig = parseImageDataUri(rawSig);
                if (parsedSig && parsedSig.buffer.length <= 2 * 1024 * 1024) {
                    normalizedSignature = parsedSig.normalizedUri;
                }
            }

            // Server-side Mandatory 7-Photo Validation (DEL-1..DEL-4 + ID-1..ID-3) + Tamper-Evident SHA-256 + Geofence (>500m) + Time-Drift (>300s)
            const REQUIRED_DELIVERY_SLOTS = ['DEL-1', 'DEL-2', 'DEL-3', 'DEL-4'];
            const REQUIRED_ID_SLOTS = ['ID-1', 'ID-2', 'ID-3'];
            const ALLOWED_DELIVERY_SET = new Set(REQUIRED_DELIVERY_SLOTS);
            const ALLOWED_ID_SET = new Set(REQUIRED_ID_SLOTS);
            const isHex64 = (v) => typeof v === 'string' && /^[a-f0-9]{64}$/i.test(v.trim());

            const validateIncomingPhotos = (arr, section, allowedSet) => {
                const validBySlot = new Map();
                if (!Array.isArray(arr)) return validBySlot;
                for (const p of arr) {
                    const code = String(p?.code || '').trim().toUpperCase();
                    if (!allowedSet.has(code)) continue;
                    if (!p?.dataUrl || typeof p.dataUrl !== 'string' || !p.dataUrl.trim().startsWith('data:image/')) continue;
                    const parsed = parseImageDataUri(p.dataUrl.trim());
                    if (!parsed || !parsed.buffer || parsed.buffer.length === 0) continue;
                    if (parsed.buffer.length > MAX_POD_PHOTO_BYTES) {
                        const err = new Error(`Photo ${code} exceeds 5 MB limit (${Math.round(parsed.buffer.length / 1024)} KB). Please capture a compressed photo.`);
                        err.statusCode = 413;
                        throw err;
                    }
                    const serverWatermarkedSha = crypto.createHash('sha256').update(parsed.buffer).digest('hex');
                    const clientOrigSha = isHex64(p.original_sha256) ? p.original_sha256.trim().toLowerCase() : serverWatermarkedSha;

                    const rawLat = p.capture_lat !== undefined && p.capture_lat !== null && String(p.capture_lat).trim() !== '' ? Number(p.capture_lat) : null;
                    const rawLng = p.capture_lng !== undefined && p.capture_lng !== null && String(p.capture_lng).trim() !== '' ? Number(p.capture_lng) : null;
                    const hasClientCoords = Number.isFinite(rawLat) && Number.isFinite(rawLng) && !(rawLat === 0 && rawLng === 0);
                    const captureLat = hasClientCoords ? rawLat : (Number.isFinite(Number(school.latitude)) ? Number(school.latitude) : 0);
                    const captureLng = hasClientCoords ? rawLng : (Number.isFinite(Number(school.longitude)) ? Number(school.longitude) : 0);
                    const geoDistM = hasClientCoords ? haversineDistanceMeters(rawLat, rawLng, school.latitude, school.longitude) : null;
                    const geofenceFlagged = geoDistM !== null && geoDistM > 500 ? 1 : 0;

                    const rawCapturedAt = p.captured_at && String(p.captured_at).trim() ? String(p.captured_at).trim() : '';
                    const parsedCapMs = rawCapturedAt ? Date.parse(rawCapturedAt) : NaN;
                    const driftSec = Number.isFinite(parsedCapMs) ? Math.round(Math.abs(serverNowMs - parsedCapMs) / 1000) : 0;
                    const timeDriftFlagged = Number.isFinite(parsedCapMs) && driftSec > 300 ? 1 : 0;

                    validBySlot.set(code, {
                        code,
                        section,
                        label: String(p.label || code).trim(),
                        normalizedUri: parsed.normalizedUri,
                        originalSha256: clientOrigSha,
                        watermarkedSha256: serverWatermarkedSha,
                        captureLat,
                        captureLng,
                        captureAlt: Number.isFinite(Number(p.altitude_msnm)) ? Number(p.altitude_msnm) : (school.altitude_m || 0),
                        capturedAtVal: rawCapturedAt || now,
                        geofenceDistanceM: geoDistM,
                        geofenceFlagged,
                        timeDriftSeconds: driftSec,
                        timeDriftFlagged
                    });
                }
                return validBySlot;
            };

            let validatedDeliveryMap;
            let validatedIdMap;
            try {
                validatedDeliveryMap = validateIncomingPhotos(body.delivery_photos, 'delivery', ALLOWED_DELIVERY_SET);
                validatedIdMap = validateIncomingPhotos(body.id_photos, 'signatory_id', ALLOWED_ID_SET);
            } catch (photoErr) {
                return sendJson(res, { error: photoErr.message }, photoErr.statusCode || 413);
            }

            // Look up existing delivery & any already-saved non-rejected POD photos (preferring a delivery that already has photos)
            let del = await db.get(
                `SELECT * FROM deliveries
                 WHERE school_id = ?
                 ORDER BY CASE WHEN EXISTS (SELECT 1 FROM pod_photos p WHERE p.delivery_id = deliveries.id) THEN 0 ELSE 1 END ASC, id DESC
                 LIMIT 1`,
                [school.id]
            );
            const existingValidSlots = new Set();
            if (del) {
                const storedPhotos = await db.query(
                    `SELECT slot_code, watermarked_path, audit_status FROM pod_photos WHERE delivery_id = ?`,
                    [del.id]
                );
                for (const sp of storedPhotos) {
                    const code = String(sp.slot_code || '').trim().toUpperCase();
                    const wp = String(sp.watermarked_path || '').trim();
                    if (wp && sp.audit_status !== 'Rejected') {
                        existingValidSlots.add(code);
                    }
                }
            }

            const missingDeliverySlots = REQUIRED_DELIVERY_SLOTS.filter(c => !validatedDeliveryMap.has(c) && !existingValidSlots.has(c));
            const missingIdSlots = REQUIRED_ID_SLOTS.filter(c => !validatedIdMap.has(c) && !existingValidSlots.has(c));
            const missingSlots = [...missingDeliverySlots, ...missingIdSlots];
            if (missingSlots.length > 0) {
                return sendJson(res, {
                    error: `Mandatory 7-Photo DepEd POD Checklist incomplete — missing ${missingSlots.length} required photo(s): ${missingSlots.join(', ')}. Capture all 4 delivery photos (DEL-1..DEL-4) and 3 signatory ID photos (ID-1..ID-3) before syncing.`,
                    missing_slots: missingSlots,
                    required_slots: [...REQUIRED_DELIVERY_SLOTS, ...REQUIRED_ID_SLOTS]
                }, 400);
            }

            await db.run(
                `UPDATE schools SET
                    delivery_status = 'Done',
                    received_by = ?,
                    received_position = ?,
                    received_contact = ?,
                    date_received = ?,
                    remarks = CASE WHEN COALESCE(remarks,'') = '' OR LOWER(remarks) LIKE '%not yet%' THEN 'Delivered' ELSE remarks END
                 WHERE id = ? AND project_id = ?`,
                [recName, recPos, recPhone, dateReceived, school.id, schoolProjectId]
            );
            await db.run("UPDATE route_stops SET status = 'Done' WHERE school_id = ?", [school.id]);

            // Create or update delivery record with receiver details & structured TIMESTAMPTZ delivered_at
            let deliveryId;
            let resolvedShipmentId = del?.shipment_id ? Number(del.shipment_id) : null;
            if (!resolvedShipmentId) {
                const matchingShip = await db.get(
                    `SELECT id FROM shipments WHERE project_id = ? AND (driver_id = ? OR LOWER(driver_name) = LOWER(?)) ORDER BY id DESC LIMIT 1`,
                    [schoolProjectId, authUser.id, authUser.name]
                );
                resolvedShipmentId = matchingShip ? Number(matchingShip.id) : null;
            }
            if (!del) {
                const ins = await db.run(
                    `INSERT INTO deliveries (project_id, shipment_id, driver_id, school_id, stop_order, cargo_description, delivery_status, arrived_at, delivered_at, paper_turnover_status, updated_at, recipient_name, recipient_designation, recipient_contact, total_cartons, status_details, signature_data)
                     VALUES (?, ?, ?, ?, 1, ?, 'Delivered', ?, ?, 'Pending Hardcopy', ?, ?, ?, ?, ?, 'Synced from Driver PWA', ?)`,
                    [schoolProjectId, resolvedShipmentId, authUser.id, school.id, `${school.assigned_lots_label || school.lot_no || 'Cargo'} (${Number(body.total_cartons || school.total_cartons || 0)} cartons)`, nowIso, nowIso, nowIso, recName, recPos, recPhone, Number(body.total_cartons || school.total_cartons || 0), normalizedSignature]
                );
                deliveryId = ins.lastInsertRowid;
            } else {
                deliveryId = del.id;
                await db.run(
                    `UPDATE deliveries
                     SET project_id = ?,
                         shipment_id = COALESCE(shipment_id, ?),
                         driver_id = COALESCE(?, driver_id),
                         delivery_status = 'Delivered',
                         delivered_at = ?,
                         paper_turnover_status = COALESCE(NULLIF(paper_turnover_status, ''), 'Pending Hardcopy'),
                         updated_at = ?,
                         status_details = 'Synced from Driver PWA',
                         recipient_name = ?,
                         recipient_designation = ?,
                         recipient_contact = ?,
                         signature_data = COALESCE(?, signature_data)
                     WHERE id = ?`,
                    [schoolProjectId, resolvedShipmentId, authUser.id, nowIso, nowIso, recName, recPos, recPhone, normalizedSignature, deliveryId]
                );
            }

            // Stamp structured delivered_at on linked shipment and initialize paper_turnover_status
            if (resolvedShipmentId) {
                try {
                    await db.run(
                        `UPDATE shipments
                         SET delivered_at = ?,
                             paper_turnover_status = COALESCE(NULLIF(paper_turnover_status, ''), 'Pending Hardcopy')
                         WHERE id = ?`,
                        [nowIso, resolvedShipmentId]
                    );
                } catch (_) {}
            }

            // Persist validated POD & Signatory ID photos directly in PostgreSQL / SQLite as Base64 data URIs with SHA-256 + Geofence + Time-Drift metadata
            let geofenceFlaggedCount = 0;
            let timeDriftFlaggedCount = 0;
            let maxGeofenceDistanceM = 0;
            let maxTimeDriftSeconds = 0;
            const persistValidatedPhotos = async (photoMap) => {
                let savedCount = 0;
                for (const p of photoMap.values()) {
                    if (p.geofenceFlagged) geofenceFlaggedCount++;
                    if (p.timeDriftFlagged) timeDriftFlaggedCount++;
                    if (p.geofenceDistanceM !== null && p.geofenceDistanceM > maxGeofenceDistanceM) maxGeofenceDistanceM = p.geofenceDistanceM;
                    if (p.timeDriftSeconds > maxTimeDriftSeconds) maxTimeDriftSeconds = p.timeDriftSeconds;

                    const existingPhoto = await db.get('SELECT id FROM pod_photos WHERE delivery_id = ? AND slot_code = ?', [deliveryId, p.code]);
                    if (existingPhoto) {
                        await db.run(
                            `UPDATE pod_photos
                             SET project_id = ?, watermarked_path = ?, capture_lat = ?, capture_lng = ?, altitude_msnm = ?, captured_at = ?,
                                 audit_status = 'Pending', rejection_reason = NULL,
                                 original_sha256 = ?, watermarked_sha256 = ?, geofence_distance_m = ?, geofence_flagged = ?, time_drift_seconds = ?, time_drift_flagged = ?
                             WHERE id = ?`,
                            [schoolProjectId, p.normalizedUri, p.captureLat, p.captureLng, p.captureAlt, p.capturedAtVal, p.originalSha256, p.watermarkedSha256, p.geofenceDistanceM, p.geofenceFlagged, p.timeDriftSeconds, p.timeDriftFlagged, existingPhoto.id]
                        );
                    } else {
                        await db.run(
                            `INSERT INTO pod_photos (project_id, delivery_id, section, slot_code, slot_label, watermarked_path, capture_lat, capture_lng, altitude_msnm, speed_kmh, captured_at, audit_status, original_sha256, watermarked_sha256, geofence_distance_m, geofence_flagged, time_drift_seconds, time_drift_flagged)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 'Pending', ?, ?, ?, ?, ?, ?)`,
                            [schoolProjectId, deliveryId, p.section, p.code, p.label, p.normalizedUri, p.captureLat, p.captureLng, p.captureAlt, p.capturedAtVal, p.originalSha256, p.watermarkedSha256, p.geofenceDistanceM, p.geofenceFlagged, p.timeDriftSeconds, p.timeDriftFlagged]
                        );
                    }
                    savedCount++;
                }
                return savedCount;
            };

            const deliverySaved = await persistValidatedPhotos(validatedDeliveryMap);
            const idSaved = await persistValidatedPhotos(validatedIdMap);

            // Auto-register Stage 1 physical IAR custody record for this delivery if not yet logged
            try {
                const existingIar = await db.get('SELECT id FROM iar_documents WHERE delivery_id = ? LIMIT 1', [deliveryId]);
                if (!existingIar) {
                    const projRow = await db.get('SELECT code FROM projects WHERE id = ?', [schoolProjectId]);
                    const projCode = String(projRow?.code || 'DEPED').toUpperCase().replace(/[^A-Z0-9]/g, '');
                    const yearStr = String(dateReceived || now).slice(0, 4) || '2026';
                    const uniqSuffix = `${school.school_id}-${deliveryId}`;
                    const iarNum = `IAR-${yearStr}-${projCode}-${uniqSuffix}`;
                    const barNum = `BAR-${projCode}-${uniqSuffix}`;
                    const holderLabel = authUser.truck_plate
                        ? `${authUser.name} (Driver • ${authUser.truck_plate})`
                        : `${authUser.name} (Field Driver)`;
                    const locLabel = authUser.truck_plate
                        ? `Driver Document Pouch (${authUser.truck_plate})`
                        : 'Field Driver Document Pouch';
                    await db.run(
                        `INSERT INTO iar_documents (
                            project_id, delivery_id, iar_number, physical_barcode, status, inspection_status,
                            custodian_name, current_holder_name, current_location, school_signed_date, remarks
                        ) VALUES (?, ?, ?, ?, 'Signed at School', 'Complete Wet-Ink', ?, ?, ?, ?, ?)`,
                        [
                            schoolProjectId,
                            deliveryId,
                            iarNum,
                            barNum,
                            `${recName} (${recPos})`,
                            holderLabel,
                            locLabel,
                            now,
                            `[${now}] Auto-logged Stage 1 (Signed at School) upon Driver PWA POD sync.`
                        ]
                    );
                }
            } catch (_) {}

            return sendJson(res, {
                ok: true,
                delivery_id: deliveryId,
                project_id: schoolProjectId,
                school_id: school.school_id,
                school_name: school.school_name,
                delivered_at: nowIso,
                paper_turnover_status: normalizePaperTurnoverStatus(del?.paper_turnover_status, 'Pending Hardcopy'),
                signature_saved: Boolean(normalizedSignature),
                integrity_summary: {
                    hashes_verified: deliverySaved + idSaved,
                    geofence_flagged_count: geofenceFlaggedCount,
                    time_drift_flagged_count: timeDriftFlaggedCount,
                    max_geofence_distance_m: maxGeofenceDistanceM,
                    max_time_drift_seconds: maxTimeDriftSeconds
                },
                photos_saved: { delivery: deliverySaved, signatory_id: idSaved, total: deliverySaved + idSaved, storage: 'database_base64' },
                receiver: { name: recName, position: recPos, contact: recPhone, date_received: dateReceived }
            });
            } catch (syncErr) {
                console.error('[Driver Sync] Error syncing stop:', syncErr?.message || syncErr);
                return sendJson(res, { error: syncErr?.message || 'Failed to sync delivery & photos.' }, syncErr?.statusCode || 500);
            } finally {
                releaseLock();
                if (driverSyncLocks.get(lockKey) === curLock) driverSyncLocks.delete(lockKey);
            }
        }

        // 8B. Report Weather / Field Delay (Accessible to Drivers & Admins; updates operational notes & alerts regional chat)
        if (pathname === '/api/v1/driver/delay-report' && method === 'POST') {
            try {
                const body = await readJsonBody(req);
                const category = normalizeDelayCategory(body.category);
                if (!category) {
                    return sendJson(res, {
                        error: `Valid delay category is required (${FIELD_DELAY_CATEGORIES.join(', ')}).`
                    }, 400);
                }

                // Resolve target school (supports school_db_id, numeric DB id, or 6-digit DepEd school_id)
                let school = null;
                if (body.school_db_id) {
                    school = await db.get('SELECT * FROM schools WHERE id = ?', [Number(body.school_db_id)]);
                }
                if (!school && body.school_id !== undefined && body.school_id !== null && String(body.school_id).trim() !== '') {
                    const rawSid = String(body.school_id).trim();
                    school = await db.get('SELECT * FROM schools WHERE project_id = ? AND school_id = ?', [activeProjectId, rawSid]);
                    if (!school && /^\d+$/.test(rawSid)) {
                        school = await db.get('SELECT * FROM schools WHERE id = ?', [Number(rawSid)]);
                    }
                    if (!school) {
                        school = await db.get('SELECT * FROM schools WHERE school_id = ? ORDER BY id ASC LIMIT 1', [rawSid]);
                    }
                }

                const schoolProjectId = Number(school?.project_id || activeProjectId || 1);
                if (!userCanAccessProject(authUser, schoolProjectId)) {
                    return sendJson(res, { error: 'Access denied for this contract workspace.' }, 403);
                }

                const driverId = isDriverRole(authUser.role)
                    ? Number(authUser.id)
                    : Number(body.driver_id || authUser.id);
                const reporterUser = driverId === Number(authUser.id)
                    ? authUser
                    : (await db.get('SELECT id, name, role, assigned_region, truck_plate FROM users WHERE id = ?', [driverId])) || authUser;

                // Resolve active shipment (explicit shipment_id or latest shipment for driver in this project)
                let shipment = null;
                if (body.shipment_id) {
                    shipment = await db.get('SELECT * FROM shipments WHERE id = ? AND project_id = ?', [Number(body.shipment_id), schoolProjectId]);
                }
                if (!shipment) {
                    shipment = await db.get(
                        `SELECT * FROM shipments
                         WHERE project_id = ? AND (driver_id = ? OR LOWER(driver_name) = LOWER(?))
                         ORDER BY id DESC LIMIT 1`,
                        [schoolProjectId, driverId, reporterUser.name || '']
                    );
                }

                const notes = String(body.notes ?? '').trim().slice(0, 600);
                const latNum = body.latitude !== undefined && body.latitude !== null && String(body.latitude).trim() !== ''
                    ? Number(body.latitude)
                    : (school ? Number(school.latitude) : null);
                const lngNum = body.longitude !== undefined && body.longitude !== null && String(body.longitude).trim() !== ''
                    ? Number(body.longitude)
                    : (school ? Number(school.longitude) : null);
                const latitude = Number.isFinite(latNum) && latNum >= -90 && latNum <= 90 ? Number(latNum.toFixed(6)) : null;
                const longitude = Number.isFinite(lngNum) && lngNum >= -180 && lngNum <= 180 ? Number(lngNum.toFixed(6)) : null;

                const reportedAt = body.reported_at && Number.isFinite(Date.parse(String(body.reported_at)))
                    ? new Date(String(body.reported_at)).toISOString()
                    : new Date().toISOString();

                const ins = await db.run(
                    `INSERT INTO field_delays (
                        project_id, school_id, school_code, shipment_id, driver_id,
                        category, notes, latitude, longitude, reported_at, status, resolution_status, resolution_note
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active', 'Open', '')`,
                    [
                        schoolProjectId,
                        school ? Number(school.id) : null,
                        school ? String(school.school_id || '') : String(body.school_code || body.school_id || '').trim(),
                        shipment ? Number(shipment.id) : null,
                        driverId,
                        category,
                        notes,
                        latitude,
                        longitude,
                        reportedAt
                    ]
                );

                // 1. Update school operational note & active route stop status if applicable
                if (school) {
                    const shortStamp = reportedAt.slice(0, 16).replace('T', ' ');
                    const delayTag = `[DELAY: ${category}${notes ? ' — ' + notes : ''} (${shortStamp})]`;
                    const existingRemarks = String(school.remarks || '').trim();
                    const nextRemarks = existingRemarks
                        ? `${delayTag} | ${existingRemarks}`.slice(0, 1000)
                        : delayTag;
                    await db.run(
                        'UPDATE schools SET remarks = ? WHERE id = ? AND project_id = ?',
                        [nextRemarks, school.id, schoolProjectId]
                    );
                    await db.run(
                        `UPDATE route_stops SET status = 'Delayed'
                         WHERE school_id = ? AND COALESCE(status, '') NOT IN ('Done', 'Delivered', 'Completed')`,
                        [school.id]
                    );
                }

                // 2. Flag active shipment status as Delayed if still in progress
                if (shipment && !['Completed', 'Delivered'].includes(String(shipment.status || ''))) {
                    await db.run("UPDATE shipments SET status = 'Delayed' WHERE id = ?", [shipment.id]);
                }

                // 3. Automatically post formatted advisory alert message into matching regional chat channel
                const targetRegion = String(school?.region || shipment?.region || reporterUser.assigned_region || '').trim();
                await db.ensureProjectChatChannels(schoolProjectId);
                let targetChannel = null;
                if (targetRegion && targetRegion !== 'All Regions') {
                    targetChannel = await db.get(
                        `SELECT * FROM chat_channels
                         WHERE project_id = ? AND type = 'region_gc' AND LOWER(region) = LOWER(?)
                         LIMIT 1`,
                        [schoolProjectId, targetRegion]
                    );
                }
                if (!targetChannel) {
                    targetChannel = await db.get(
                        `SELECT * FROM chat_channels
                         WHERE project_id = ? AND type = 'all_coordinators'
                         LIMIT 1`,
                        [schoolProjectId]
                    );
                }

                let chatMessageId = null;
                if (targetChannel) {
                    const icon = getDelayCategoryIcon(category);
                    const schoolLine = school
                        ? `School: ${school.school_name} (ID: ${school.school_id}) • ${school.municipality || ''}${school.region ? ', ' + school.region : ''}`
                        : (shipment ? `Shipment: ${shipment.tracking_number} (${shipment.region || targetRegion || 'Active Route'})` : 'Active Field Route');
                    const gpsLine = (latitude !== null && longitude !== null)
                        ? `GPS: ${latitude.toFixed(5)}, ${longitude.toFixed(5)}`
                        : '';
                    const alertLines = [
                        `${icon} FIELD DELAY ADVISORY — [${category}]`,
                        schoolLine,
                        `Driver: ${reporterUser.name || authUser.name}${reporterUser.truck_plate ? ' (' + reporterUser.truck_plate + ')' : ''}`,
                        gpsLine,
                        notes ? `Notes: ${notes}` : '',
                        `Reported: ${reportedAt.slice(0, 16).replace('T', ' ')} UTC`
                    ].filter(Boolean);
                    const alertText = alertLines.join('\n');

                    const msgIns = await db.run(
                        `INSERT INTO chat_messages (channel_id, sender_id, recipient_id, message, attachment_url, is_read, created_at)
                         VALUES (?, ?, NULL, ?, '', 0, ?)`,
                        [targetChannel.id, authUser.id, alertText, reportedAt]
                    );
                    chatMessageId = Number(msgIns.lastInsertRowid || 0);

                    const enrichedMsg = {
                        id: chatMessageId,
                        channel_id: Number(targetChannel.id),
                        sender_id: authUser.id,
                        recipient_id: null,
                        message: alertText,
                        attachment_url: '',
                        is_read: 0,
                        created_at: reportedAt,
                        sender_name: authUser.name,
                        sender_role: authUser.role,
                        sender_region: authUser.assigned_region,
                        sender_truck_plate: authUser.truck_plate,
                        role_badge: formatUserRoleBadge(authUser)
                    };

                    broadcastChatEvent('message', {
                        channel_id: Number(targetChannel.id),
                        channel_type: targetChannel.type,
                        project_id: Number(targetChannel.project_id),
                        participant_ids: [],
                        message: enrichedMsg
                    });
                }

                const savedDelay = await db.get('SELECT * FROM field_delays WHERE id = ?', [ins.lastInsertRowid]);
                return sendJson(res, {
                    ok: true,
                    delay: {
                        ...savedDelay,
                        icon: getDelayCategoryIcon(category),
                        school_name: school?.school_name || '',
                        region: targetRegion,
                        driver_name: reporterUser.name || authUser.name
                    },
                    chat_channel_id: targetChannel ? Number(targetChannel.id) : null,
                    chat_channel_name: targetChannel?.name || null,
                    chat_message_id: chatMessageId
                }, 201);
            } catch (err) {
                return sendJson(res, { error: err?.message || 'Failed to record field delay report.' }, 400);
            }
        }

        // 8C. List & Manage Field Delay Reports (Scoped to Active Project + Region Coordinator Lock)
        if (pathname === '/api/v1/field-delays' && method === 'GET') {
            if (!requireApiPermission(res, authUser, ['manage_shipments', 'manage_routes', 'view_dashboard'])) return;
            const schoolParam = (url.searchParams.get('school_id') || '').trim();
            const shipmentParam = (url.searchParams.get('shipment_id') || '').trim();
            const driverParam = (url.searchParams.get('driver_id') || '').trim();
            const statusParam = (url.searchParams.get('status') || 'all').trim().toLowerCase();
            const rawReg = url.searchParams.get('region') || 'All Regions';
            const effectiveReg = getEffectiveRegion(rawReg);
            const limit = Math.min(200, Math.max(1, Number(url.searchParams.get('limit') || 50)));

            const conds = ['fd.project_id = ?'];
            const params = [activeProjectId];

            if (effectiveReg && effectiveReg !== 'All Regions' && effectiveReg !== 'NATIONWIDE') {
                conds.push('COALESCE(s.region, sh.region, u.assigned_region) = ?');
                params.push(effectiveReg);
            }
            if (statusParam === 'active' || statusParam === 'open') {
                conds.push("COALESCE(fd.status, 'Active') != 'Resolved'");
            } else if (statusParam === 'resolved') {
                conds.push("COALESCE(fd.status, 'Active') = 'Resolved'");
            }
            if (driverParam && /^\d+$/.test(driverParam)) {
                conds.push('fd.driver_id = ?');
                params.push(Number(driverParam));
            }
            if (schoolParam) {
                if (/^\d+$/.test(schoolParam)) {
                    conds.push('(fd.school_id = ? OR fd.school_code = ? OR s.school_id = ?)');
                    params.push(Number(schoolParam), schoolParam, schoolParam);
                } else {
                    conds.push('(fd.school_code = ? OR s.school_id = ?)');
                    params.push(schoolParam, schoolParam);
                }
            }
            if (shipmentParam && /^\d+$/.test(shipmentParam)) {
                conds.push('fd.shipment_id = ?');
                params.push(Number(shipmentParam));
            }

            const rows = await db.query(
                `SELECT fd.*, s.school_id as school_dep_id, s.school_name, s.region as school_region, s.division, s.municipality,
                        s.delivery_status as school_delivery_status,
                        u.name as driver_name, u.truck_plate,
                        bu.name as backup_driver_name, bu.truck_plate as backup_driver_plate,
                        ru.name as resolved_by_name,
                        sh.tracking_number, sh.region as shipment_region, sh.status as shipment_status
                 FROM field_delays fd
                 LEFT JOIN schools s ON s.id = fd.school_id
                 LEFT JOIN users u ON u.id = fd.driver_id
                 LEFT JOIN users bu ON bu.id = fd.backup_driver_id
                 LEFT JOIN users ru ON ru.id = fd.resolved_by
                 LEFT JOIN shipments sh ON sh.id = fd.shipment_id
                 WHERE ${conds.join(' AND ')}
                 ORDER BY CASE WHEN COALESCE(fd.status, 'Active') = 'Resolved' THEN 1 ELSE 0 END ASC, fd.reported_at DESC, fd.id DESC
                 LIMIT ?`,
                [...params, limit]
            );

            return sendJson(res, {
                delays: rows.map(d => ({
                    ...d,
                    status: d.status || 'Active',
                    resolution_status: normalizeResolutionStatus(d.resolution_status, d.status === 'Resolved' ? 'Resolved' : 'Open'),
                    backup_driver_id: d.backup_driver_id ? Number(d.backup_driver_id) : null,
                    backup_driver_name: d.backup_driver_name || '',
                    backup_driver_plate: d.backup_driver_plate || '',
                    resolution_note: d.resolution_note || d.resolution_notes || '',
                    school_code: d.school_code || d.school_dep_id || '',
                    region: d.school_region || d.shipment_region || '',
                    icon: getDelayCategoryIcon(d.category)
                })),
                project: activeProject
            });
        }

        const delayBackupMatch = pathname.match(/^\/api\/v1\/field-delays\/(\d+)\/backup-candidates$/);
        if (delayBackupMatch && method === 'GET') {
            if (isDriverRole(authUser.role)) {
                return sendJson(res, { error: 'Forbidden' }, 403);
            }
            if (!requireApiPermission(res, authUser, ['view_dashboard', 'manage_shipments', 'manage_routes', 'manage_vehicles', 'view_messages'])) return;
            const delayId = Number(delayBackupMatch[1]);
            const existing = await db.get(
                `SELECT fd.*, s.region as school_region, sh.region as shipment_region, u.assigned_region as driver_region
                 FROM field_delays fd
                 LEFT JOIN schools s ON s.id = fd.school_id
                 LEFT JOIN shipments sh ON sh.id = fd.shipment_id
                 LEFT JOIN users u ON u.id = fd.driver_id
                 WHERE fd.id = ? AND fd.project_id = ?`,
                [delayId, activeProjectId]
            );
            if (!existing) {
                return sendJson(res, { error: 'Delay report not found in active project.' }, 404);
            }
            const targetRegion = String(existing.school_region || existing.shipment_region || existing.driver_region || '').trim();
            const summary = await getDriverWorkloadSummary(activeProjectId, null);
            const candidates = buildBackupCandidatesList(summary.drivers, targetRegion, existing.driver_id);
            return sendJson(res, {
                delay_id: delayId,
                region: targetRegion || 'All Regions',
                same_region_count: candidates.filter(c => c.same_region).length,
                candidates
            });
        }

        const resolveDelayMatch = pathname.match(/^\/api\/v1\/field-delays\/(\d+)\/resolve$/);
        if (resolveDelayMatch && (method === 'PATCH' || method === 'POST')) {
            if (isDriverRole(authUser.role)) {
                return sendJson(res, { error: 'Only coordinators or administrators can resolve delay incidents.' }, 403);
            }
            if (!requireApiPermission(res, authUser, ['manage_shipments', 'manage_routes', 'view_messages', 'view_dashboard'])) return;
            const delayId = Number(resolveDelayMatch[1]);
            const existing = await db.get('SELECT * FROM field_delays WHERE id = ? AND project_id = ?', [delayId, activeProjectId]);
            if (!existing) {
                return sendJson(res, { error: 'Delay report not found in active project.' }, 404);
            }
            const body = await readJsonBody(req).catch(() => ({}));
            const resolutionStatus = normalizeResolutionStatus(body.resolution_status, 'Resolved');
            const rawNote = body.resolution_note !== undefined ? body.resolution_note : body.resolution_notes;
            const resolutionNote = String(rawNote ?? existing.resolution_note ?? existing.resolution_notes ?? '').trim().slice(0, 600);
            const hasBackupField = Object.prototype.hasOwnProperty.call(body, 'backup_driver_id');
            let backupDriverId = hasBackupField
                ? (body.backup_driver_id ? Number(body.backup_driver_id) : null)
                : (existing.backup_driver_id ? Number(existing.backup_driver_id) : null);
            let backupDriver = null;
            if (backupDriverId) {
                backupDriver = await db.get("SELECT id, name, truck_plate, assigned_region FROM users WHERE id = ? AND role = 'Field Driver'", [backupDriverId]);
                if (!backupDriver) backupDriverId = null;
            }

            const nowIso = new Date().toISOString();
            const isResolved = resolutionStatus === 'Resolved';
            const nextStatus = isResolved ? 'Resolved' : 'Active';

            await db.run(
                `UPDATE field_delays
                 SET status = ?, resolution_status = ?, backup_driver_id = ?, resolution_note = ?, resolution_notes = ?,
                     resolved_at = ?, resolved_by = ?
                 WHERE id = ? AND project_id = ?`,
                [
                    nextStatus,
                    resolutionStatus,
                    backupDriverId,
                    resolutionNote,
                    resolutionNote,
                    isResolved ? nowIso : existing.resolved_at,
                    isResolved ? authUser.id : existing.resolved_by,
                    delayId,
                    activeProjectId
                ]
            );

            // Restore route_stops & shipments ONLY when marked Resolved and no other active delays remain
            if (isResolved && existing.school_id) {
                const remSchool = await db.get(
                    `SELECT COUNT(*) as c FROM field_delays
                     WHERE project_id = ? AND school_id = ? AND COALESCE(status, 'Active') != 'Resolved'`,
                    [activeProjectId, existing.school_id]
                );
                if (Number(remSchool?.c || 0) === 0) {
                    await db.run(
                        `UPDATE route_stops SET status = 'Pending'
                         WHERE school_id = ? AND status = 'Delayed'`,
                        [existing.school_id]
                    );
                }
            }

            if (isResolved && existing.shipment_id) {
                const remShip = await db.get(
                    `SELECT COUNT(*) as c FROM field_delays
                     WHERE project_id = ? AND shipment_id = ? AND COALESCE(status, 'Active') != 'Resolved'`,
                    [activeProjectId, existing.shipment_id]
                );
                if (Number(remShip?.c || 0) === 0) {
                    await db.run(
                        `UPDATE shipments SET status = 'In-Transit'
                         WHERE id = ? AND status = 'Delayed'`,
                        [existing.shipment_id]
                    );
                }
            }

            // Broadcast resolution / backup request update to matching regional chat channel
            try {
                const school = existing.school_id ? await db.get('SELECT * FROM schools WHERE id = ?', [existing.school_id]) : null;
                const shipment = existing.shipment_id ? await db.get('SELECT * FROM shipments WHERE id = ?', [existing.shipment_id]) : null;
                const driver = existing.driver_id ? await db.get('SELECT id, name, assigned_region FROM users WHERE id = ?', [existing.driver_id]) : null;
                const targetRegion = String(school?.region || shipment?.region || driver?.assigned_region || '').trim();
                await db.ensureProjectChatChannels(activeProjectId);
                let targetChannel = null;
                if (targetRegion && targetRegion !== 'All Regions') {
                    targetChannel = await db.get(
                        `SELECT * FROM chat_channels WHERE project_id = ? AND type = 'region_gc' AND LOWER(region) = LOWER(?) LIMIT 1`,
                        [activeProjectId, targetRegion]
                    );
                }
                if (!targetChannel) {
                    targetChannel = await db.get(
                        `SELECT * FROM chat_channels WHERE project_id = ? AND type = 'all_coordinators' LIMIT 1`,
                        [activeProjectId]
                    );
                }
                if (targetChannel) {
                    const targetLabel = school
                        ? `${school.school_name} (ID: ${school.school_id})`
                        : (shipment ? `Shipment ${shipment.tracking_number}` : 'Active Field Route');
                    const backupLine = backupDriver
                        ? `Backup Driver Assigned: ${backupDriver.name}${backupDriver.truck_plate ? ' (' + backupDriver.truck_plate + ')' : ''}`
                        : '';
                    const headerLine = isResolved
                        ? `✅ ISSUE RESOLVED — [${existing.category}]`
                        : (resolutionStatus === 'Backup Requested'
                            ? `🚚 BACKUP REQUESTED — [${existing.category}]`
                            : `🔄 INCIDENT REOPENED — [${existing.category}]`);
                    const lines = [
                        headerLine,
                        `School: ${targetLabel}`,
                        backupLine,
                        `${isResolved ? 'Resolved By' : 'Updated By'}: ${authUser.name} (${authUser.role})`,
                        resolutionNote ? `Resolution Note: ${resolutionNote}` : '',
                        `Time: ${nowIso.slice(0, 16).replace('T', ' ')} UTC`
                    ].filter(Boolean);
                    const msgText = lines.join('\n');
                    const msgIns = await db.run(
                        `INSERT INTO chat_messages (channel_id, sender_id, recipient_id, message, attachment_url, is_read, created_at)
                         VALUES (?, ?, NULL, ?, '', 0, ?)`,
                        [targetChannel.id, authUser.id, msgText, nowIso]
                    );
                    broadcastChatEvent('message', {
                        channel_id: Number(targetChannel.id),
                        channel_type: targetChannel.type,
                        project_id: Number(targetChannel.project_id),
                        participant_ids: [],
                        message: {
                            id: Number(msgIns.lastInsertRowid || 0),
                            channel_id: Number(targetChannel.id),
                            sender_id: authUser.id,
                            recipient_id: null,
                            message: msgText,
                            attachment_url: '',
                            is_read: 0,
                            created_at: nowIso,
                            sender_name: authUser.name,
                            sender_role: authUser.role,
                            sender_region: authUser.assigned_region,
                            sender_truck_plate: authUser.truck_plate,
                            role_badge: formatUserRoleBadge(authUser)
                        }
                    });
                }
            } catch (_) {}

            const updated = await db.get(
                `SELECT fd.*, s.school_id as school_dep_id, s.school_name, s.region as school_region, s.division, s.municipality,
                        u.name as driver_name, u.truck_plate,
                        bu.name as backup_driver_name, bu.truck_plate as backup_driver_plate,
                        ru.name as resolved_by_name,
                        sh.tracking_number, sh.region as shipment_region
                 FROM field_delays fd
                 LEFT JOIN schools s ON s.id = fd.school_id
                 LEFT JOIN users u ON u.id = fd.driver_id
                 LEFT JOIN users bu ON bu.id = fd.backup_driver_id
                 LEFT JOIN users ru ON ru.id = fd.resolved_by
                 LEFT JOIN shipments sh ON sh.id = fd.shipment_id
                 WHERE fd.id = ?`,
                [delayId]
            );
            return sendJson(res, {
                ok: true,
                delay: updated ? {
                    ...updated,
                    status: updated.status || nextStatus,
                    resolution_status: normalizeResolutionStatus(updated.resolution_status, resolutionStatus),
                    backup_driver_id: updated.backup_driver_id ? Number(updated.backup_driver_id) : null,
                    backup_driver_name: updated.backup_driver_name || '',
                    backup_driver_plate: updated.backup_driver_plate || '',
                    resolution_note: updated.resolution_note || updated.resolution_notes || '',
                    school_code: updated.school_code || updated.school_dep_id || '',
                    region: updated.school_region || updated.shipment_region || '',
                    icon: getDelayCategoryIcon(updated.category)
                } : null
            });
        }

        const delDelayMatch = pathname.match(/^\/api\/v1\/field-delays\/(\d+)$/);
        if (delDelayMatch && method === 'DELETE') {
            if (!requireApiPermission(res, authUser, 'manage_shipments')) return;
            const delayId = Number(delDelayMatch[1]);
            const existing = await db.get('SELECT * FROM field_delays WHERE id = ? AND project_id = ?', [delayId, activeProjectId]);
            if (!existing) {
                return sendJson(res, { error: 'Delay report not found in active project.' }, 404);
            }
            await db.run('DELETE FROM field_delays WHERE id = ? AND project_id = ?', [delayId, activeProjectId]);
            return sendJson(res, { ok: true, deleted_id: delayId });
        }

        // 9. POD Audit Desk Data (Scoped to Active Project — Admin / Coordinator only, LEFT JOINs & newest synced first)
        if (pathname === '/api/v1/pod-audit' && method === 'GET') {
            if (!requireApiPermission(res, authUser, 'view_pod_audit')) return;
            const delRows = await db.query(
                `SELECT d.*, s.school_id as school_code, s.school_name, s.region, s.division, s.municipality, s.contract_no, s.lot_no,
                        s.latitude, s.longitude, s.altitude_m, s.lot2_carton, s.lot9_carton, s.lot11_carton, s.total_cartons as school_total_cartons,
                        s.received_by, s.received_position, s.received_contact, s.date_received, s.remarks, s."authorization",
                        u.name as driver_name, u.truck_plate as driver_truck_plate,
                        sh.tracking_number,
                        pr.code as project_code, pr.name as project_name
                 FROM deliveries d
                 LEFT JOIN schools s ON s.id = d.school_id
                 LEFT JOIN users u ON u.id = d.driver_id
                 LEFT JOIN shipments sh ON sh.id = d.shipment_id
                 LEFT JOIN projects pr ON pr.id = COALESCE(s.project_id, d.project_id, 1)
                 WHERE COALESCE(s.project_id, d.project_id, 1) = ?
                   AND EXISTS (SELECT 1 FROM pod_photos p WHERE p.delivery_id = d.id)
                 ORDER BY CASE WHEN d.delivered_at IS NOT NULL AND d.delivered_at != '' THEN 0 ELSE 1 END ASC,
                          d.delivered_at DESC,
                          CASE WHEN d.updated_at IS NOT NULL THEN 0 ELSE 1 END ASC,
                          d.updated_at DESC,
                          d.id DESC
                 LIMIT 200`,
                [activeProjectId]
            );
            // Avoid pulling multi-MB Base64 blobs in list query: replace data URIs with lightweight marker in SQL
            const allPhotos = await db.query(
                `SELECT p.id, p.project_id, p.delivery_id, p.section, p.slot_code, p.slot_label,
                        CASE WHEN p.watermarked_path LIKE 'data:image/%' THEN '__DB_BASE64__' ELSE p.watermarked_path END as watermarked_path,
                        p.capture_lat, p.capture_lng, p.altitude_msnm, p.speed_kmh, p.captured_at, p.audit_status, p.rejection_reason,
                        p.original_sha256, p.watermarked_sha256, p.geofence_distance_m, p.geofence_flagged, p.time_drift_seconds, p.time_drift_flagged
                 FROM pod_photos p
                 LEFT JOIN deliveries d ON d.id = p.delivery_id
                 LEFT JOIN schools s ON s.id = d.school_id
                 WHERE COALESCE(s.project_id, d.project_id, p.project_id, 1) = ?
                 ORDER BY p.slot_code ASC`,
                [activeProjectId]
            );
            const deliveries = delRows.map(d => {
                const schoolCtx = { ...d, school_id: d.school_code, total_cartons: d.total_cartons || d.school_total_cartons };
                return {
                    ...d,
                    delivered_at: formatTimestampIso(d.delivered_at || d.date_received),
                    paper_turnover_date: formatTimestampIso(d.paper_turnover_date),
                    paper_turnover_status: normalizePaperTurnoverStatus(d.paper_turnover_status, 'Pending Hardcopy'),
                    updated_at: formatTimestampIso(d.updated_at),
                    delivery_photos: allPhotos
                        .filter(p => Number(p.delivery_id) === Number(d.id) && p.section === 'delivery')
                        .map(p => resolvePodPhoto(p, schoolCtx, d)),
                    id_photos: allPhotos
                        .filter(p => Number(p.delivery_id) === Number(d.id) && p.section === 'signatory_id')
                        .map(p => resolvePodPhoto(p, schoolCtx, d))
                };
            });
            const stats = {
                total: allPhotos.length,
                approved: allPhotos.filter(p => p.audit_status === 'Approved').length,
                pending: allPhotos.filter(p => p.audit_status === 'Pending').length,
                rejected: allPhotos.filter(p => p.audit_status === 'Rejected').length,
                schools_with_photos: deliveries.length
            };
            return sendJson(res, { deliveries, stats, project: activeProject }, 200, { 'Cache-Control': 'no-store' });
        }

        const podSchoolMatch = pathname.match(/^\/api\/v1\/pod-audit\/school\/([^/]+)$/);
        if (podSchoolMatch && method === 'GET') {
            if (!requireApiPermission(res, authUser, 'view_pod_audit')) return;
            const key = decodeURIComponent(podSchoolMatch[1]);
            const school = await db.get('SELECT * FROM schools WHERE project_id = ? AND school_id = ?', [activeProjectId, key])
                || (/^\d+$/.test(key) ? await db.get('SELECT * FROM schools WHERE project_id = ? AND id = ?', [activeProjectId, Number(key)]) : null);
            if (!school) return sendJson(res, { error: 'School not found in active project.' }, 404);

            const schoolProject = await db.get('SELECT * FROM projects WHERE id = ?', [school.project_id || activeProjectId]);
            // Prefer the delivery that actually has uploaded POD photos, then newest delivered_at / id
            let del = await db.get(
                `SELECT * FROM deliveries
                 WHERE school_id = ?
                 ORDER BY CASE WHEN EXISTS (SELECT 1 FROM pod_photos p WHERE p.delivery_id = deliveries.id) THEN 0 ELSE 1 END ASC,
                          CASE WHEN delivered_at IS NOT NULL AND delivered_at != '' THEN 0 ELSE 1 END ASC,
                          delivered_at DESC, id DESC
                 LIMIT 1`,
                [school.id]
            );
            let photos = del
                ? await db.query(
                    `SELECT id, project_id, delivery_id, section, slot_code, slot_label,
                            CASE WHEN watermarked_path LIKE 'data:image/%' THEN '__DB_BASE64__' ELSE watermarked_path END as watermarked_path,
                            capture_lat, capture_lng, altitude_msnm, speed_kmh, captured_at, audit_status, rejection_reason,
                            original_sha256, watermarked_sha256, geofence_distance_m, geofence_flagged, time_drift_seconds, time_drift_flagged
                     FROM pod_photos WHERE delivery_id = ? ORDER BY slot_code ASC`,
                    [del.id]
                )
                : [];
            const resolvedPhotos = photos.map(p => resolvePodPhoto(p, school, del));

            const enrichedSchool = enrichSchoolDynamicLots(school);
            const delSig = del && typeof del.signature_data === 'string' && del.signature_data.startsWith('data:image/') ? del.signature_data : null;
            const resolvedRecName = (del?.recipient_name || school.received_by || school.contact_person || '').trim();
            const resolvedRecPos = (del?.recipient_designation || school.received_position || school.contact_position || '').trim();
            const resolvedRecPhone = (del?.recipient_contact || school.received_contact || school.contact_number || '').trim();
            const deliveryPayload = del
                ? {
                    ...del,
                    delivered_at: formatTimestampIso(del.delivered_at || school.date_received),
                    paper_turnover_date: formatTimestampIso(del.paper_turnover_date),
                    paper_turnover_status: normalizePaperTurnoverStatus(del.paper_turnover_status, 'Pending Hardcopy'),
                    updated_at: formatTimestampIso(del.updated_at),
                    recipient_name: resolvedRecName,
                    recipient_designation: resolvedRecPos,
                    recipient_contact: resolvedRecPhone,
                    signature_data: delSig,
                    receiver_name: resolvedRecName,
                    receiver_designation: resolvedRecPos,
                    receiver_mobile: resolvedRecPhone,
                    receiver_signature: delSig,
                    has_signature: Boolean(delSig)
                }
                : {
                    id: null,
                    school_id: school.id,
                    school_code: school.school_id,
                    school_name: school.school_name,
                    region: school.region,
                    division: school.division,
                    municipality: school.municipality,
                    contract_no: school.contract_no || schoolProject?.contract_no || '',
                    lot_no: school.lot_no,
                    delivery_status: school.delivery_status,
                    delivered_at: formatTimestampIso(isCompletedDeliveryStatus(school.delivery_status) ? school.date_received : null),
                    paper_turnover_date: null,
                    paper_turnover_status: 'Pending Hardcopy',
                    recipient_name: resolvedRecName,
                    recipient_designation: resolvedRecPos,
                    recipient_contact: resolvedRecPhone,
                    signature_data: null,
                    receiver_name: resolvedRecName,
                    receiver_designation: resolvedRecPos,
                    receiver_mobile: resolvedRecPhone,
                    receiver_signature: null,
                    has_signature: false,
                    date_received: school.date_received || '',
                    remarks: school.remarks || '',
                    authorization: school.authorization || ''
                };
            return sendJson(res, {
                project: schoolProject || activeProject,
                school: { ...enrichedSchool, project_code: schoolProject?.code || activeProject.code, project_name: schoolProject?.name || activeProject.name },
                delivery: deliveryPayload,
                delivery_photos: resolvedPhotos.filter(p => p.section === 'delivery'),
                id_photos: resolvedPhotos.filter(p => p.section === 'signatory_id')
            }, 200, { 'Cache-Control': 'no-store' });
        }

        // 9B. Photo Archive Folder Listing & ZIP Export (/api/v1/photo-archive & /api/v1/photo-archive/export.zip)
        if (pathname === '/api/v1/photo-archive' && method === 'GET') {
            if (!requireApiPermission(res, authUser, 'view_pod_audit')) return;
            const regionFilter = (url.searchParams.get('region') || '').trim();
            const q = (url.searchParams.get('q') || '').trim().toLowerCase();
            const rows = await db.query(
                `SELECT s.id as school_db_id, s.school_id as school_code, s.school_name, s.region, s.division, s.municipality,
                        d.id as delivery_id, d.delivered_at, d.paper_turnover_date, d.paper_turnover_status, d.recipient_name,
                        p.id as photo_id, p.section, p.slot_code, p.slot_label, p.audit_status, p.captured_at,
                        p.original_sha256, p.watermarked_sha256, p.geofence_distance_m, p.geofence_flagged, p.time_drift_seconds, p.time_drift_flagged,
                        CASE WHEN p.watermarked_path LIKE 'data:image/%' THEN '__DB_BASE64__' ELSE p.watermarked_path END as watermarked_path
                 FROM pod_photos p
                 LEFT JOIN deliveries d ON d.id = p.delivery_id
                 LEFT JOIN schools s ON s.id = d.school_id
                 WHERE COALESCE(s.project_id, d.project_id, p.project_id, 1) = ?
                 ORDER BY CASE WHEN d.delivered_at IS NOT NULL AND d.delivered_at != '' THEN 0 ELSE 1 END ASC,
                          d.delivered_at DESC, d.id DESC, p.slot_code ASC`,
                [activeProjectId]
            );
            const foldersMap = new Map();
            for (const r of rows) {
                if (regionFilter && regionFilter !== 'All Regions' && r.region !== regionFilter) continue;
                if (q && !(String(r.school_name || '').toLowerCase().includes(q) || String(r.school_code || '').toLowerCase().includes(q) || String(r.region || '').toLowerCase().includes(q))) continue;
                const key = String(r.school_code || r.school_db_id || r.delivery_id);
                if (!foldersMap.has(key)) {
                    foldersMap.set(key, {
                        school_db_id: Number(r.school_db_id || 0),
                        school_id: r.school_code || String(r.school_db_id || r.delivery_id),
                        school_name: r.school_name || `Delivery #${r.delivery_id}`,
                        region: r.region || 'Unassigned Region',
                        division: r.division || '',
                        municipality: r.municipality || '',
                        delivery_id: Number(r.delivery_id || 0),
                        delivered_at: formatTimestampIso(r.delivered_at) || '',
                        paper_turnover_date: formatTimestampIso(r.paper_turnover_date),
                        paper_turnover_status: normalizePaperTurnoverStatus(r.paper_turnover_status, 'Pending Hardcopy'),
                        recipient_name: r.recipient_name || '',
                        photos: []
                    });
                }
                const resolved = resolvePodPhoto({
                    id: r.photo_id,
                    section: r.section,
                    slot_code: r.slot_code,
                    slot_label: r.slot_label,
                    watermarked_path: r.watermarked_path,
                    audit_status: r.audit_status,
                    captured_at: r.captured_at,
                    original_sha256: r.original_sha256,
                    watermarked_sha256: r.watermarked_sha256,
                    geofence_distance_m: r.geofence_distance_m,
                    geofence_flagged: r.geofence_flagged,
                    time_drift_seconds: r.time_drift_seconds,
                    time_drift_flagged: r.time_drift_flagged
                }, { school_id: r.school_code, school_name: r.school_name, region: r.region }, { id: r.delivery_id });
                foldersMap.get(key).photos.push(resolved);
            }
            const folders = [...foldersMap.values()];
            const regions = sortRegionNames([...new Set(folders.map(f => f.region).filter(Boolean))]);
            return sendJson(res, {
                project: activeProject,
                folders,
                regions,
                total_folders: folders.length,
                total_photos: folders.reduce((sum, f) => sum + f.photos.length, 0)
            }, 200, { 'Cache-Control': 'no-store' });
        }

        if (pathname === '/api/v1/photo-archive/export.zip' && method === 'GET') {
            if (!requireApiPermission(res, authUser, 'export_reports')) return;
            const schoolCode = (url.searchParams.get('school_id') || '').trim();
            const regionFilter = (url.searchParams.get('region') || '').trim();
            const conds = ['s.project_id = ?'];
            const qParams = [activeProjectId];
            if (schoolCode) {
                conds.push('s.school_id = ?');
                qParams.push(schoolCode);
            }
            if (regionFilter && regionFilter !== 'All Regions') {
                conds.push('s.region = ?');
                qParams.push(regionFilter);
            }
            const rows = await db.query(
                `SELECT s.school_id as school_code, s.school_name, s.region, p.slot_code, p.watermarked_path, p.original_sha256, p.watermarked_sha256
                 FROM pod_photos p
                 JOIN deliveries d ON d.id = p.delivery_id
                 JOIN schools s ON s.id = d.school_id
                 WHERE ${conds.join(' AND ')}
                 ORDER BY s.region ASC, s.school_id ASC, p.slot_code ASC
                 LIMIT 200`,
                qParams
            );
            const entries = [];
            const manifestLines = ['school_id,school_name,region,slot_code,watermarked_sha256,original_sha256'];
            const safeSeg = (s) => String(s || 'item').replace(/[^a-zA-Z0-9._-]+/g, '_').slice(0, 60);
            for (const r of rows) {
                const raw = String(r.watermarked_path || '').trim();
                let imgBuf = null;
                let ext = 'jpg';
                if (raw.startsWith('data:image/')) {
                    const parsed = parseImageDataUri(raw);
                    if (parsed) {
                        imgBuf = parsed.buffer;
                        ext = parsed.ext || 'jpg';
                    }
                } else if (raw.startsWith('/')) {
                    const fp = path.join(__dirname, 'public', raw.replace(/^\/+/, ''));
                    if (fs.existsSync(fp) && fs.statSync(fp).isFile()) {
                        imgBuf = fs.readFileSync(fp);
                        ext = path.extname(fp).replace(/^\./, '') || 'svg';
                    }
                }
                if (!imgBuf) continue;
                const entryPath = `${safeSeg(activeProject.code)}/${safeSeg(r.region)}/${safeSeg(r.school_code)}_${safeSeg(r.school_name)}/${safeSeg(r.slot_code)}.${ext}`;
                entries.push({ name: entryPath, data: imgBuf });
                manifestLines.push(`${r.school_code},"${String(r.school_name || '').replace(/"/g, '""')}","${r.region || ''}",${r.slot_code},${r.watermarked_sha256 || ''},${r.original_sha256 || ''}`);
            }
            entries.push({ name: `${safeSeg(activeProject.code)}/SHA256_AUDIT_MANIFEST.csv`, data: Buffer.from(manifestLines.join('\n'), 'utf8') });
            const zipBuf = buildZipBuffer(entries);
            const dlName = schoolCode
                ? `GKE_POD_${safeSeg(activeProject.code)}_${safeSeg(schoolCode)}.zip`
                : `GKE_POD_Archive_${safeSeg(activeProject.code)}.zip`;
            res.writeHead(200, {
                'Content-Type': 'application/zip',
                'Content-Disposition': `attachment; filename="${dlName}"`,
                'Content-Length': String(zipBuf.length),
                'Cache-Control': 'no-store'
            });
            return res.end(zipBuf);
        }

        // Cached Binary Image Endpoint for PostgreSQL/SQLite Base64 POD Photos (keeps /api/v1/pod-audit fast)
        const podImageMatch = pathname.match(/^\/api\/v1\/pod-photos\/(\d+)\/image$/);
        if (podImageMatch && method === 'GET') {
            if (!isDriverRole(authUser.role) && !requireApiPermission(res, authUser, ['view_pod_audit', 'export_reports'])) return;
            const photoId = Number(podImageMatch[1]);
            const row = await db.get(
                `SELECT p.*, d.school_id as del_school_id, d.recipient_name, d.recipient_designation, d.recipient_contact, d.delivered_at,
                        COALESCE(s.project_id, p.project_id, 1) as resolved_project_id
                 FROM pod_photos p
                 LEFT JOIN deliveries d ON d.id = p.delivery_id
                 LEFT JOIN schools s ON s.id = d.school_id
                 WHERE p.id = ?`,
                [photoId]
            );
            if (!row) return sendJson(res, { error: 'POD photo not found.' }, 404);
            if (!userCanAccessProject(authUser, row.resolved_project_id)) {
                return sendJson(res, { error: 'Access denied for this project.' }, 403);
            }

            const rawPath = String(row.watermarked_path || '').trim();

            // 1. Base64 image stored directly in PostgreSQL / SQLite
            if (rawPath.startsWith('data:image/')) {
                const parsed = parseImageDataUri(rawPath);
                if (!parsed) return sendJson(res, { error: 'Corrupted image data in database.' }, 500);
                const hash = crypto.createHash('sha1').update(parsed.buffer).digest('hex').slice(0, 16);
                const etag = `"pod-${photoId}-${hash}"`;
                if (req.headers['if-none-match'] === etag) {
                    res.writeHead(304, {
                        ETag: etag,
                        'Cache-Control': 'private, max-age=86400, immutable'
                    });
                    return res.end();
                }
                res.writeHead(200, {
                    'Content-Type': parsed.mime,
                    'Content-Length': parsed.buffer.length,
                    ETag: etag,
                    'Cache-Control': 'private, max-age=86400, immutable'
                });
                return res.end(parsed.buffer);
            }

            // 2. Legacy local-disk upload path: serve if present, otherwise return explicit 404 (NO silent mock SVG!)
            if (rawPath.startsWith('/uploads/')) {
                const safeRel = path.normalize(rawPath).replace(/^(\.\.(\/|\\|$))+/, '');
                const absFile = path.join(__dirname, 'public', safeRel);
                if (!fs.existsSync(absFile) || !fs.statSync(absFile).isFile()) {
                    return sendJson(res, { error: 'Uploaded POD photo missing from ephemeral disk storage — driver re-capture required.', is_missing: true }, 404);
                }
                const buf = fs.readFileSync(absFile);
                const ext = path.extname(absFile).toLowerCase();
                const mimeMap = { '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg', '.png': 'image/png', '.webp': 'image/webp', '.gif': 'image/gif', '.svg': 'image/svg+xml' };
                const hash = crypto.createHash('sha1').update(buf).digest('hex').slice(0, 16);
                const etag = `"pod-disk-${photoId}-${hash}"`;
                if (req.headers['if-none-match'] === etag) {
                    res.writeHead(304, { ETag: etag, 'Cache-Control': 'private, max-age=86400' });
                    return res.end();
                }
                res.writeHead(200, {
                    'Content-Type': mimeMap[ext] || 'application/octet-stream',
                    'Content-Length': buf.length,
                    ETag: etag,
                    'Cache-Control': 'private, max-age=86400'
                });
                return res.end(buf);
            }

            // 3. Seeded demo mock asset (/assets/pod-mock/* or empty placeholder)
            const school = row.del_school_id ? await db.get('SELECT * FROM schools WHERE id = ?', [row.del_school_id]) : null;
            const svgDataUri = buildDynamicPodPhotoDataUri(row.slot_code || 'DEL-1', school, row);
            const parsedSvg = parseImageDataUri(svgDataUri);
            if (!parsedSvg) return sendJson(res, { error: 'Demo preview unavailable.' }, 404);
            res.writeHead(200, {
                'Content-Type': parsedSvg.mime,
                'Content-Length': parsedSvg.buffer.length,
                'Cache-Control': 'private, max-age=3600'
            });
            return res.end(parsedSvg.buffer);
        }

        const podAuditMatch = pathname.match(/^\/api\/v1\/pod-photos\/(\d+)\/audit$/);
        if (podAuditMatch && method === 'PATCH') {
            if (!requireApiPermission(res, authUser, 'view_pod_audit')) return;
            const photoId = Number(podAuditMatch[1]);
            const body = await readJsonBody(req);
            const newAuditStatus = body.audit_status || 'Approved';
            const reason = body.rejection_reason ? String(body.rejection_reason).trim() : null;

            const photo = await db.get(
                `SELECT p.*, COALESCE(s.project_id, p.project_id, 1) as resolved_project_id
                 FROM pod_photos p
                 LEFT JOIN deliveries d ON d.id = p.delivery_id
                 LEFT JOIN schools s ON s.id = d.school_id
                 WHERE p.id = ?`,
                [photoId]
            );
            if (!photo) return sendJson(res, { error: 'POD photo not found.' }, 404);
            const resolvedPid = Number(photo.resolved_project_id || 1);
            if (!userCanAccessProject(authUser, resolvedPid) || resolvedPid !== activeProjectId) {
                return sendJson(res, { error: 'POD photo does not belong to the active project workspace.' }, 403);
            }

            await db.run('UPDATE pod_photos SET audit_status = ?, rejection_reason = ? WHERE id = ?', [newAuditStatus, reason, photoId]);

            // Sync delivery/school/route_stop color status + notify driver if rejected
            const del = await db.get('SELECT * FROM deliveries WHERE id = ?', [photo.delivery_id]);
            if (del) {
                const school = await db.get('SELECT * FROM schools WHERE id = ?', [del.school_id]);
                const sibs = await db.query('SELECT audit_status FROM pod_photos WHERE delivery_id = ?', [del.id]);
                const anyRejected = sibs.some(s => s.audit_status === 'Rejected');
                const allApproved = sibs.length > 0 && sibs.every(s => s.audit_status === 'Approved');

                if (anyRejected) {
                    await db.run("UPDATE deliveries SET delivery_status = 'Rejected', rejection_remarks = ? WHERE id = ?", [reason, del.id]);
                    await db.run("UPDATE route_stops SET status = 'Rejected' WHERE school_id = ?", [del.school_id]);
                    await db.run("UPDATE schools SET delivery_status = 'Rejected' WHERE id = ?", [del.school_id]);
                    if (newAuditStatus === 'Rejected' && reason) {
                        const now = new Date().toISOString().slice(0, 16).replace('T', ' ');
                        const nowIso = new Date().toISOString();
                        const alertText = `🔴 POD RE-TAKE NEEDED [${school?.school_name || 'School'} (ID: ${school?.school_id || 'N/A'}) • ${photo.slot_code}]: ${reason}`;
                        await db.run(
                            `INSERT INTO messages (project_id, sender_type, sender_name, sender_role, driver_id, school_id, region, message, created_at)
                             VALUES (?, 'coordinator', ?, ?, ?, ?, ?, ?, ?)`,
                            [resolvedPid, authUser.name, authUser.role, del.driver_id || authUser.id, del.school_id, school?.region || 'All Regions', alertText, now]
                        );

                        // Also deliver real-time Operations Chat notification (Driver DM + Regional GC) via chat_messages + SSE
                        try {
                            await db.ensureProjectChatChannels(resolvedPid);
                            const postedChannels = new Set();
                            const postAlertToChannel = async (ch, recipientId = null, participantIds = []) => {
                                if (!ch || postedChannels.has(Number(ch.id))) return;
                                postedChannels.add(Number(ch.id));
                                const msgIns = await db.run(
                                    `INSERT INTO chat_messages (channel_id, sender_id, recipient_id, message, attachment_url, is_read, created_at)
                                     VALUES (?, ?, ?, ?, '', 0, ?)`,
                                    [ch.id, authUser.id, recipientId, alertText, nowIso]
                                );
                                broadcastChatEvent('message', {
                                    channel_id: Number(ch.id),
                                    channel_type: ch.type,
                                    project_id: Number(ch.project_id || resolvedPid),
                                    participant_ids: participantIds,
                                    message: {
                                        id: Number(msgIns.lastInsertRowid || 0),
                                        channel_id: Number(ch.id),
                                        sender_id: authUser.id,
                                        recipient_id: recipientId,
                                        message: alertText,
                                        attachment_url: '',
                                        is_read: 0,
                                        created_at: nowIso,
                                        sender_name: authUser.name,
                                        sender_role: authUser.role,
                                        sender_region: authUser.assigned_region,
                                        sender_truck_plate: authUser.truck_plate,
                                        role_badge: formatUserRoleBadge(authUser)
                                    }
                                });
                            };

                            // 1. Direct message to the assigned driver (if known and distinct from reviewer)
                            let targetDriverId = del.driver_id ? Number(del.driver_id) : null;
                            if (!targetDriverId && del.shipment_id) {
                                const sh = await db.get('SELECT driver_id FROM shipments WHERE id = ?', [del.shipment_id]);
                                if (sh?.driver_id) targetDriverId = Number(sh.driver_id);
                            }
                            if (targetDriverId && targetDriverId !== Number(authUser.id)) {
                                const dmCh = await findOrCreateDirectChannel(resolvedPid, authUser.id, targetDriverId);
                                await postAlertToChannel(dmCh, targetDriverId, [Number(authUser.id), targetDriverId]);
                            }

                            // 2. Regional group chat (or HQ fallback) so dispatchers & regional drivers see the alert
                            const targetRegion = String(school?.region || '').trim();
                            let regCh = null;
                            if (targetRegion && targetRegion !== 'All Regions') {
                                regCh = await db.get(
                                    `SELECT * FROM chat_channels WHERE project_id = ? AND type = 'region_gc' AND LOWER(region) = LOWER(?) LIMIT 1`,
                                    [resolvedPid, targetRegion]
                                );
                            }
                            if (!regCh) {
                                regCh = await db.get(
                                    `SELECT * FROM chat_channels WHERE project_id = ? AND type = 'all_coordinators' LIMIT 1`,
                                    [resolvedPid]
                                );
                            }
                            await postAlertToChannel(regCh, null, []);
                        } catch (_) {}
                    }
                } else if (allApproved) {
                    await db.run("UPDATE deliveries SET delivery_status = 'Delivered', rejection_remarks = NULL WHERE id = ?", [del.id]);
                    await db.run("UPDATE route_stops SET status = 'Done' WHERE school_id = ?", [del.school_id]);
                    await db.run("UPDATE schools SET delivery_status = 'Done' WHERE id = ?", [del.school_id]);
                }
            }
            return sendJson(res, { ok: true, audit_status: newAuditStatus, rejection_reason: reason });
        }

        // 9B. Physical IAR / PTR / DR Chain-of-Custody API (Scoped to Active Project + Staff RBAC)
        const VALID_IAR_STAGES = ['Signed at School', 'In-Transit', 'Received at Warehouse', 'Submitted to DepEd'];

        if (pathname === '/api/v1/iar-documents' && method === 'GET') {
            if (!requireApiPermission(res, authUser, ['view_pod_audit', 'manage_shipments'])) return;
            const reqReg = getEffectiveRegion(url.searchParams.get('region'));
            const q = String(url.searchParams.get('q') || '').trim().toLowerCase();
            const statusFilter = String(url.searchParams.get('status') || '').trim();

            const where = ['COALESCE(i.project_id, s.project_id, 1) = ?'];
            const params = [activeProjectId];
            if (reqReg && reqReg !== 'All Regions' && reqReg !== 'NATIONWIDE') {
                where.push('s.region = ?');
                params.push(reqReg);
            }

            const allRows = await db.query(
                `SELECT i.*,
                        d.delivered_at, d.recipient_name, d.recipient_designation, d.delivery_status,
                        s.id as school_db_id, s.school_id as school_code, s.school_name, s.region, s.division, s.municipality, s.contract_no, s.lot_no
                 FROM iar_documents i
                 LEFT JOIN deliveries d ON d.id = i.delivery_id
                 LEFT JOIN schools s ON s.id = d.school_id
                 WHERE ${where.join(' AND ')}
                 ORDER BY i.id DESC`,
                params
            );

            const counts = {
                total: allRows.length,
                signed: allRows.filter(r => r.status === 'Signed at School').length,
                in_transit: allRows.filter(r => r.status === 'In-Transit' || r.status === 'In-Transit Custody').length,
                warehouse: allRows.filter(r => r.status === 'Received at Warehouse').length,
                submitted: allRows.filter(r => r.status === 'Submitted to DepEd').length
            };

            const filtered = allRows.filter(r => {
                if (statusFilter && statusFilter !== 'all') {
                    if (statusFilter === 'In-Transit') {
                        if (r.status !== 'In-Transit' && r.status !== 'In-Transit Custody') return false;
                    } else if (r.status !== statusFilter) {
                        return false;
                    }
                }
                if (q) {
                    const hay = [
                        r.iar_number, r.physical_barcode, r.school_code, r.school_name,
                        r.region, r.division, r.municipality, r.current_holder_name,
                        r.current_location, r.status, r.custodian_name, r.remarks
                    ].map(v => String(v || '').toLowerCase()).join(' ');
                    if (!hay.includes(q)) return false;
                }
                return true;
            });

            // Provide recent delivered / project schools for the "Log New IAR / Handoff" selector
            const schoolWhere = ['project_id = ?'];
            const schoolParams = [activeProjectId];
            if (reqReg && reqReg !== 'All Regions' && reqReg !== 'NATIONWIDE') {
                schoolWhere.push('region = ?');
                schoolParams.push(reqReg);
            }
            const candidateSchools = await db.query(
                `SELECT id, school_id, school_name, region, division, municipality, delivery_status, received_by, contact_person
                 FROM schools
                 WHERE ${schoolWhere.join(' AND ')}
                 ORDER BY CASE WHEN delivery_status IN ('Done','Delivered','Completed') THEN 0 ELSE 1 END, id ASC
                 LIMIT 150`,
                schoolParams
            );

            return sendJson(res, {
                project: activeProject,
                counts,
                documents: filtered,
                schools: candidateSchools,
                stages: VALID_IAR_STAGES
            });
        }

        if (pathname === '/api/v1/iar-documents' && method === 'POST') {
            if (!requireApiPermission(res, authUser, ['view_pod_audit', 'manage_shipments'])) return;
            try {
                const body = await readJsonBody(req);
                let school = null;
                if (body.school_db_id) {
                    school = await db.get('SELECT * FROM schools WHERE id = ? AND project_id = ?', [Number(body.school_db_id), activeProjectId]);
                }
                if (!school && body.school_id) {
                    const rawSid = String(body.school_id).trim();
                    school = await db.get('SELECT * FROM schools WHERE project_id = ? AND school_id = ?', [activeProjectId, rawSid])
                        || (/^\d+$/.test(rawSid) ? await db.get('SELECT * FROM schools WHERE project_id = ? AND id = ?', [activeProjectId, Number(rawSid)]) : null);
                }

                let deliveryId = body.delivery_id ? Number(body.delivery_id) : null;
                if (deliveryId) {
                    const delRow = await db.get('SELECT * FROM deliveries WHERE id = ? AND project_id = ?', [deliveryId, activeProjectId]);
                    if (!delRow) return sendJson(res, { error: 'Linked delivery not found in active project.' }, 404);
                    if (!school && delRow.school_id) {
                        school = await db.get('SELECT * FROM schools WHERE id = ? AND project_id = ?', [delRow.school_id, activeProjectId]);
                    }
                } else if (school) {
                    let delRow = await db.get('SELECT * FROM deliveries WHERE school_id = ? AND project_id = ? ORDER BY id DESC LIMIT 1', [school.id, activeProjectId]);
                    if (!delRow) {
                        const nowStr = new Date().toISOString().slice(0, 16).replace('T', ' ');
                        const insDel = await db.run(
                            `INSERT INTO deliveries (project_id, school_id, driver_id, stop_order, cargo_description, delivery_status, delivered_at, recipient_name, recipient_designation, total_cartons, status_details)
                             VALUES (?, ?, ?, 1, ?, ?, ?, ?, ?, ?, 'Linked via IAR Custody Tracker')`,
                            [
                                activeProjectId,
                                school.id,
                                authUser.id,
                                `${school.assigned_lots_label || school.lot_no || 'Educational Equipment'} (${Number(school.total_cartons || 0)} cartons)`,
                                school.delivery_status === 'Done' ? 'Delivered' : (school.delivery_status || 'Delivered'),
                                nowStr,
                                school.received_by || school.contact_person || 'Property Custodian',
                                school.received_position || school.contact_position || 'Property Custodian',
                                Number(school.total_cartons || 0)
                            ]
                        );
                        deliveryId = insDel.lastInsertRowid;
                    } else {
                        deliveryId = delRow.id;
                    }
                } else {
                    return sendJson(res, { error: 'Please select a valid school from the active contract workspace.' }, 400);
                }

                const nowStr = new Date().toISOString().slice(0, 16).replace('T', ' ');
                const projCode = String(activeProject.code || 'DEPED').toUpperCase().replace(/[^A-Z0-9]/g, '');
                const suffix = `${school?.school_id || deliveryId}-${String(Date.now()).slice(-4)}`;
                const iarNumber = String(body.iar_number || '').trim() || `IAR-${nowStr.slice(0, 4)}-${projCode}-${suffix}`;
                const physicalBarcode = String(body.physical_barcode || '').trim() || `BAR-${projCode}-${suffix}`;
                const status = VALID_IAR_STAGES.includes(body.status) ? body.status : 'Signed at School';
                const inspectionStatus = String(body.inspection_status || 'Complete Wet-Ink').trim();
                const currentHolder = String(body.current_holder_name || authUser.name || 'Warehouse Custodian').trim();
                const currentLocation = String(body.current_location || 'Brgy. Tiguman, Digos City Staging Hub').trim();
                const schoolSignedDate = String(body.school_signed_date || nowStr).trim();
                const inspector1 = String(body.inspector_1_name || '').trim();
                const inspector2 = String(body.inspector_2_name || '').trim();
                const custodianName = String(body.custodian_name || school?.received_by || school?.contact_person || '').trim();
                const userNote = String(body.remarks || '').trim();
                const remarks = `[${nowStr}] Logged as ${status} by ${authUser.name} (${currentLocation})${userNote ? ' — ' + userNote : ''}`;

                const dup = await db.get(
                    'SELECT id FROM iar_documents WHERE LOWER(iar_number) = LOWER(?) OR LOWER(physical_barcode) = LOWER(?)',
                    [iarNumber, physicalBarcode]
                );
                if (dup) {
                    return sendJson(res, { error: 'An IAR document with that IAR Number or Physical Barcode already exists.' }, 409);
                }

                const ins = await db.run(
                    `INSERT INTO iar_documents (
                        project_id, delivery_id, iar_number, physical_barcode, status, inspection_status,
                        inspector_1_name, inspector_2_name, custodian_name, current_holder_name, current_location,
                        school_signed_date, remarks
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                    [
                        activeProjectId, deliveryId, iarNumber, physicalBarcode, status, inspectionStatus,
                        inspector1, inspector2, custodianName, currentHolder, currentLocation,
                        schoolSignedDate, remarks
                    ]
                );

                const created = await db.get(
                    `SELECT i.*, s.school_id as school_code, s.school_name, s.region, s.division, s.municipality
                     FROM iar_documents i
                     LEFT JOIN deliveries d ON d.id = i.delivery_id
                     LEFT JOIN schools s ON s.id = d.school_id
                     WHERE i.id = ?`,
                    [ins.lastInsertRowid]
                );
                return sendJson(res, { ok: true, document: created }, 201);
            } catch (err) {
                const msg = String(err?.message || '');
                if (/UNIQUE constraint failed|duplicate key|ER_DUP_ENTRY/i.test(msg)) {
                    return sendJson(res, { error: 'Duplicate IAR Number or Physical Barcode.' }, 409);
                }
                return sendJson(res, { error: msg || 'Failed to log IAR document.' }, 400);
            }
        }

        const iarIdMatch = pathname.match(/^\/api\/v1\/iar-documents\/(\d+)$/);
        if (iarIdMatch && (method === 'PATCH' || method === 'PUT')) {
            if (!requireApiPermission(res, authUser, ['view_pod_audit', 'manage_shipments'])) return;
            const iarId = Number(iarIdMatch[1]);
            const existing = await db.get(
                `SELECT i.*, COALESCE(i.project_id, s.project_id, 1) as resolved_project_id
                 FROM iar_documents i
                 LEFT JOIN deliveries d ON d.id = i.delivery_id
                 LEFT JOIN schools s ON s.id = d.school_id
                 WHERE i.id = ?`,
                [iarId]
            );
            if (!existing || Number(existing.resolved_project_id) !== activeProjectId) {
                return sendJson(res, { error: 'IAR document not found in active contract workspace.' }, 404);
            }

            const body = await readJsonBody(req);
            const nextStatus = VALID_IAR_STAGES.includes(body.status) ? body.status : existing.status;
            const nextHolder = String(body.current_holder_name ?? '').trim() || existing.current_holder_name || authUser.name;
            const nextLocation = String(body.current_location ?? '').trim() || existing.current_location;
            const nextCondition = String(body.inspection_status ?? '').trim() || existing.inspection_status || 'Complete Wet-Ink';
            const nextInspector1 = body.inspector_1_name !== undefined ? String(body.inspector_1_name || '').trim() : existing.inspector_1_name;
            const nextInspector2 = body.inspector_2_name !== undefined ? String(body.inspector_2_name || '').trim() : existing.inspector_2_name;
            const nextCustodian = body.custodian_name !== undefined ? String(body.custodian_name || '').trim() : existing.custodian_name;

            const nowStr = new Date().toISOString().slice(0, 16).replace('T', ' ');
            const handoffNote = String(body.remarks || '').trim();
            const trailEntry = `[${nowStr}] ${existing.status} → ${nextStatus} | Holder: ${nextHolder} | Loc: ${nextLocation} | By: ${authUser.name}${handoffNote ? ' — ' + handoffNote : ''}`;
            const combinedRemarks = existing.remarks ? `${trailEntry}\n${existing.remarks}` : trailEntry;

            await db.run(
                `UPDATE iar_documents
                 SET project_id = ?, status = ?, inspection_status = ?, current_holder_name = ?, current_location = ?,
                     inspector_1_name = ?, inspector_2_name = ?, custodian_name = ?, remarks = ?
                 WHERE id = ?`,
                [
                    activeProjectId, nextStatus, nextCondition, nextHolder, nextLocation,
                    nextInspector1, nextInspector2, nextCustodian, combinedRemarks, iarId
                ]
            );

            const updated = await db.get(
                `SELECT i.*, s.school_id as school_code, s.school_name, s.region, s.division, s.municipality
                 FROM iar_documents i
                 LEFT JOIN deliveries d ON d.id = i.delivery_id
                 LEFT JOIN schools s ON s.id = d.school_id
                 WHERE i.id = ?`,
                [iarId]
            );
            return sendJson(res, { ok: true, document: updated });
        }

        if (iarIdMatch && method === 'DELETE') {
            if (!requireApiPermission(res, authUser, ['view_pod_audit', 'manage_shipments'])) return;
            const iarId = Number(iarIdMatch[1]);
            const existing = await db.get('SELECT id, project_id FROM iar_documents WHERE id = ? AND project_id = ?', [iarId, activeProjectId]);
            if (!existing) return sendJson(res, { error: 'IAR document not found in active project.' }, 404);
            await db.run('DELETE FROM iar_documents WHERE id = ? AND project_id = ?', [iarId, activeProjectId]);
            return sendJson(res, { ok: true, deleted_id: iarId });
        }

        // 10. Excel (.xlsx) Import & Export (Scoped to Active Project + Staff RBAC)
        if (pathname === '/api/v1/excel/import' && method === 'POST') {
            if (!requireApiPermission(res, authUser, ['manage_routes', 'manage_shipments', 'manage_users'])) return;
            try {
                const rawBuf = await readRawBody(req, 35 * 1024 * 1024);
                if (!rawBuf.length) return sendJson(res, { error: 'Empty file uploaded.' }, 400);
                const targetPid = Number(url.searchParams.get('project_id') || activeProjectId);
                if (!userCanAccessProject(authUser, targetPid)) {
                    return sendJson(res, { error: 'Access denied for target project workspace.' }, 403);
                }
                const targetProj = await db.get('SELECT * FROM projects WHERE id = ?', [targetPid]);
                if (!targetProj) return sendJson(res, { error: 'Target project workspace not found.' }, 404);
                const result = await importWorkbookBuffer(rawBuf, targetProj.id, targetProj);
                await db.ensureProjectChatChannels(targetProj.id);
                return sendJson(res, { ok: true, project: targetProj, ...result });
            } catch (err) {
                return sendJson(res, { error: 'Excel parsing failed: ' + err.message }, 400);
            }
        }

        if (pathname === '/api/v1/excel/export' && method === 'GET') {
            if (!requireApiPermission(res, authUser, 'export_reports')) return;
            try {
                const reqReg = getEffectiveRegion(url.searchParams.get('region'));
                const regionArg = reqReg && reqReg !== 'All Regions' && reqReg !== 'NATIONWIDE' ? reqReg : null;
                const xlsxBuf = await exportUpdatedWorkbookBuffer(activeProjectId, regionArg);
                const stamp = new Date().toISOString().slice(0, 10);
                const projSlug = String(activeProject.code || 'PROJECT').replace(/[^A-Za-z0-9_-]+/g, '_');
                const suffix = regionArg ? '_' + regionArg.replace(/\s+/g, '_') : '_All_Regions';
                const filename = `GKE_${projSlug}_Updated_Status${suffix}_${stamp}.xlsx`;
                res.writeHead(200, {
                    'Content-Type': 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'Content-Disposition': `attachment; filename="${filename}"`,
                    'Content-Length': xlsxBuf.length
                });
                return res.end(xlsxBuf);
            } catch (err) {
                return sendJson(res, { error: 'Excel export failed: ' + err.message }, 500);
            }
        }

        // -----------------------------------------------------------------
        // USER MANAGEMENT (manage_users permission) & DB EXPLORER (Super Admin)
        // -----------------------------------------------------------------
        if (pathname.startsWith('/api/v1/admin/') || pathname === '/api/v1/users' || pathname.startsWith('/api/v1/users/')) {
            const isDbExplorerRoute = pathname.startsWith('/api/v1/admin/db/');
            if (isDbExplorerRoute) {
                if (authUser.role !== 'Super Admin') {
                    return sendJson(res, { error: 'Super Admin access required for Database Explorer.' }, 403);
                }
            } else {
                if (!requireApiPermission(res, authUser, 'manage_users')) return;
            }

            // Users CRUD (supports both /api/v1/admin/users and /api/v1/users)
            if ((pathname === '/api/v1/admin/users' || pathname === '/api/v1/users') && method === 'GET') {
                const rows = await db.query(
                    `SELECT u.id, u.name, u.email, u.role, u.role_title, u.permissions, u.project_id, u.allowed_projects, u.assigned_region, u.phone, u.license_no, u.truck_plate, u.status, u.last_login_at, u.created_at,
                            p.code as project_code, p.name as project_name
                     FROM users u
                     LEFT JOIN projects p ON p.id = u.project_id
                     ORDER BY u.id ASC`
                );
                return sendJson(res, {
                    users: rows.map(sanitizeUser),
                    permission_definitions: PERMISSION_DEFINITIONS
                });
            }

            if ((pathname === '/api/v1/admin/users' || pathname === '/api/v1/users') && method === 'POST') {
                const b = await readJsonBody(req);
                if (!b.name || !b.email || !b.password) return sendJson(res, { error: 'Name, email, and password are required.' }, 400);
                const roleVal = String(b.role || 'Field Driver').trim();
                if (roleVal === 'Super Admin' && authUser.role !== 'Super Admin') {
                    return sendJson(res, { error: 'Only a Super Admin can create another Super Admin account.' }, 403);
                }
                try {
                    const assignedRegion = String(b.assigned_region ?? '').trim() || 'All Regions';
                    const roleTitle = b.role_title !== undefined && String(b.role_title || '').trim() !== ''
                        ? String(b.role_title).trim().slice(0, 120)
                        : null;
                    const normalizedPerms = sanitizePermissionsForStorage(b.permissions, roleVal);
                    const permsStorage = normalizedPerms ? JSON.stringify(normalizedPerms) : null;
                    const r = await db.run(
                        `INSERT INTO users (name, email, password_hash, role, role_title, permissions, project_id, allowed_projects, assigned_region, phone, license_no, truck_plate, status, created_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                        [
                            String(b.name).trim(),
                            String(b.email).trim().toLowerCase(),
                            hashPassword(b.password),
                            roleVal,
                            roleTitle,
                            permsStorage,
                            Number(b.project_id || activeProjectId || 1),
                            b.allowed_projects || 'ALL',
                            assignedRegion,
                            String(b.phone || '').trim(),
                            String(b.license_no || '').trim(),
                            String(b.truck_plate || '').trim(),
                            b.status || 'Active',
                            new Date().toISOString()
                        ]
                    );
                    const createdUser = sanitizeUser(await db.get('SELECT * FROM users WHERE id = ?', [r.lastInsertRowid]));
                    return sendJson(res, { ok: true, id: r.lastInsertRowid, user: createdUser }, 201);
                } catch (err) {
                    return sendJson(res, { error: err.message }, 400);
                }
            }

            const userResetMatch = pathname.match(/^\/api\/v1\/(?:admin\/)?users\/(\d+)\/reset-password$/);
            if (userResetMatch && method === 'POST') {
                const uid = Number(userResetMatch[1]);
                const targetUser = await db.get('SELECT id, role FROM users WHERE id = ?', [uid]);
                if (!targetUser) return sendJson(res, { error: 'User not found.' }, 404);
                if (targetUser.role === 'Super Admin' && authUser.role !== 'Super Admin') {
                    return sendJson(res, { error: 'Only a Super Admin can reset a Super Admin password.' }, 403);
                }
                const b = await readJsonBody(req);
                if (!b.password || String(b.password).length < 6) return sendJson(res, { error: 'Password must be at least 6 characters.' }, 400);
                await db.run('UPDATE users SET password_hash = ? WHERE id = ?', [hashPassword(b.password), uid]);
                return sendJson(res, { ok: true });
            }

            const userIdMatch = pathname.match(/^\/api\/v1\/(?:admin\/)?users\/(\d+)$/);
            if (userIdMatch && method === 'PUT') {
                const uid = Number(userIdMatch[1]);
                const b = await readJsonBody(req);
                const existing = await db.get('SELECT * FROM users WHERE id = ?', [uid]);
                if (!existing) return sendJson(res, { error: 'User not found.' }, 404);
                const nextName = String(b.name ?? existing.name).trim();
                const nextEmail = String(b.email ?? existing.email).trim().toLowerCase();
                const nextRole = String(b.role ?? existing.role).trim();
                if ((existing.role === 'Super Admin' || nextRole === 'Super Admin') && authUser.role !== 'Super Admin') {
                    return sendJson(res, { error: 'Only a Super Admin can modify or assign the Super Admin role.' }, 403);
                }
                const nextRoleTitle = b.role_title !== undefined
                    ? (String(b.role_title || '').trim() ? String(b.role_title).trim().slice(0, 120) : null)
                    : (existing.role_title || null);
                let nextPermsStorage;
                if (b.permissions !== undefined) {
                    const normalizedPerms = sanitizePermissionsForStorage(b.permissions, nextRole);
                    nextPermsStorage = normalizedPerms ? JSON.stringify(normalizedPerms) : null;
                } else if (existing.permissions !== null && existing.permissions !== undefined && existing.permissions !== '') {
                    const existingPermsObj = typeof existing.permissions === 'string'
                        ? existing.permissions
                        : JSON.stringify(existing.permissions);
                    nextPermsStorage = existingPermsObj;
                } else {
                    nextPermsStorage = null;
                }
                const nextTruckPlate = b.truck_plate !== undefined ? String(b.truck_plate || '').trim() : (existing.truck_plate || '');
                const nextStatus = b.status || existing.status || 'Active';
                const assignedRegion = b.assigned_region !== undefined
                    ? (String(b.assigned_region ?? '').trim() || 'All Regions')
                    : (existing.assigned_region || 'All Regions');
                await db.run(
                    `UPDATE users SET name = ?, email = ?, role = ?, role_title = ?, permissions = ?, project_id = ?, allowed_projects = ?, assigned_region = ?, phone = ?, truck_plate = ?, status = ? WHERE id = ?`,
                    [
                        nextName,
                        nextEmail,
                        nextRole,
                        nextRoleTitle,
                        nextPermsStorage,
                        Number(b.project_id || existing.project_id || 1),
                        b.allowed_projects || existing.allowed_projects || 'ALL',
                        assignedRegion,
                        b.phone !== undefined ? String(b.phone || '').trim() : (existing.phone || ''),
                        nextTruckPlate,
                        nextStatus,
                        uid
                    ]
                );

                // Propagate user updates cleanly across vehicles, shipments, and routes
                if (!isDriverRole(nextRole) || nextStatus === 'Inactive') {
                    await db.run("UPDATE vehicles SET assigned_driver_id = NULL, assigned_driver_name = 'Unassigned' WHERE assigned_driver_id = ?", [uid]);
                    await db.run('UPDATE users SET assigned_vehicle_id = NULL WHERE id = ?', [uid]);
                } else {
                    await db.run('UPDATE vehicles SET assigned_driver_name = ? WHERE assigned_driver_id = ?', [nextName, uid]);
                }
                await db.run('UPDATE shipments SET driver_name = ? WHERE driver_id = ?', [nextName, uid]);
                if (nextTruckPlate) {
                    await db.run('UPDATE routes SET truck_plate = ? WHERE driver_id = ?', [nextTruckPlate, uid]);
                }

                const updatedUser = sanitizeUser(await db.get('SELECT * FROM users WHERE id = ?', [uid]));
                return sendJson(res, { ok: true, user: updatedUser });
            }
            if (userIdMatch && method === 'DELETE') {
                const uid = Number(userIdMatch[1]);
                if (uid === authUser.id) return sendJson(res, { error: 'Cannot delete your own active admin account.' }, 400);
                const existing = await db.get('SELECT id, name, role FROM users WHERE id = ?', [uid]);
                if (!existing) return sendJson(res, { error: 'User not found.' }, 404);
                if (existing.role === 'Super Admin' && authUser.role !== 'Super Admin') {
                    return sendJson(res, { error: 'Only a Super Admin can delete a Super Admin account.' }, 403);
                }

                // Clean up ALL dependent references so no orphaned/stale driver data remains across any view
                await db.run('DELETE FROM sessions WHERE user_id = ?', [uid]);
                await db.run("UPDATE vehicles SET assigned_driver_id = NULL, assigned_driver_name = 'Unassigned' WHERE assigned_driver_id = ?", [uid]);

                const userRoutes = await db.query('SELECT id FROM routes WHERE driver_id = ?', [uid]);
                for (const ur of userRoutes) {
                    await db.run('DELETE FROM route_stops WHERE route_id = ?', [ur.id]);
                }
                await db.run('DELETE FROM routes WHERE driver_id = ?', [uid]);
                await db.run("UPDATE shipments SET driver_id = NULL, driver_name = 'Unassigned' WHERE driver_id = ?", [uid]);
                await db.run('UPDATE deliveries SET driver_id = NULL WHERE driver_id = ?', [uid]);
                await db.run('DELETE FROM field_delays WHERE driver_id = ?', [uid]);
                await db.run('UPDATE field_delays SET backup_driver_id = NULL WHERE backup_driver_id = ?', [uid]);
                await db.run('UPDATE field_delays SET resolved_by = NULL WHERE resolved_by = ?', [uid]);
                await db.run('DELETE FROM chat_channel_reads WHERE user_id = ?', [uid]);

                // Remove direct message channels involving the deleted user
                const dmChannels = await db.query(
                    "SELECT id, dm_key FROM chat_channels WHERE type = 'direct' AND (dm_key LIKE ? OR dm_key LIKE ?)",
                    [`dm:${uid}:%`, `dm:%:${uid}`]
                );
                for (const ch of dmChannels) {
                    const parts = getDmParticipants(ch.dm_key);
                    if (parts.includes(uid)) {
                        await db.run('DELETE FROM chat_messages WHERE channel_id = ?', [ch.id]);
                        await db.run('DELETE FROM chat_channel_reads WHERE channel_id = ?', [ch.id]);
                        await db.run('DELETE FROM chat_channels WHERE id = ?', [ch.id]);
                    }
                }

                await db.run('DELETE FROM users WHERE id = ?', [uid]);
                return sendJson(res, { ok: true, deleted_id: uid });
            }

            // Database Explorer & Table Editor
            if (pathname === '/api/v1/admin/db/tables' && method === 'GET') {
                const tables = await db.getTableMeta();
                return sendJson(res, { dialect: db.dialect, connectionInfo: db.connectionInfo, tables });
            }

            const tblRowMatch = pathname.match(/^\/api\/v1\/admin\/db\/table\/([a-zA-Z0-9_]+)\/(\d+)$/);
            if (tblRowMatch) {
                const tbl = tblRowMatch[1];
                const rowId = Number(tblRowMatch[2]);
                if (!ALLOWED_TABLES.includes(tbl)) return sendJson(res, { error: 'Table not allowed' }, 400);

                if (method === 'PUT') {
                    const b = await readJsonBody(req);
                    const cols = (await db.getTableColumns(tbl)).filter(c => !c.pk && c.name !== 'password_hash');
                    const sets = [];
                    const vals = [];
                    for (const col of cols) {
                        if (Object.prototype.hasOwnProperty.call(b, col.name)) {
                            sets.push(`"${col.name}" = ?`);
                            vals.push(b[col.name] === '' ? null : b[col.name]);
                        }
                    }
                    if (sets.length > 0) {
                        vals.push(rowId);
                        await db.run(`UPDATE ${tbl} SET ${sets.join(', ')} WHERE id = ?`, vals);
                    }
                    return sendJson(res, { ok: true });
                }
                if (method === 'DELETE') {
                    await db.run(`DELETE FROM ${tbl} WHERE id = ?`, [rowId]);
                    return sendJson(res, { ok: true });
                }
            }

            const tblMatch = pathname.match(/^\/api\/v1\/admin\/db\/table\/([a-zA-Z0-9_]+)$/);
            if (tblMatch) {
                const tbl = tblMatch[1];
                if (!ALLOWED_TABLES.includes(tbl)) return sendJson(res, { error: 'Table not allowed' }, 400);
                const columns = await db.getTableColumns(tbl);

                if (method === 'GET') {
                    const page = Math.max(1, Number(url.searchParams.get('page') || 1));
                    const limit = Math.min(100, Math.max(1, Number(url.searchParams.get('limit') || 25)));
                    const search = (url.searchParams.get('search') || '').trim();
                    const offset = (page - 1) * limit;

                    let where = '';
                    let params = [];
                    if (search) {
                        const textCols = columns.filter(c => c.name !== 'password_hash').slice(0, 6);
                        where = 'WHERE ' + textCols.map(c => `LOWER(CAST("${c.name}" AS TEXT)) LIKE LOWER(?)`).join(' OR ');
                        params = textCols.map(() => `%${search}%`);
                    }
                    const cnt = await db.get(`SELECT COUNT(*) as c FROM ${tbl} ${where}`, params);
                    const rows = await db.query(`SELECT * FROM ${tbl} ${where} ORDER BY id DESC LIMIT ? OFFSET ?`, [...params, limit, offset]);
                    const sanitizedRows = tbl === 'users'
                        ? rows.map(r => {
                            const { password_hash, ...rest } = r;
                            if (rest.permissions && typeof rest.permissions === 'object') {
                                rest.permissions = JSON.stringify(rest.permissions);
                            }
                            return rest;
                        })
                        : rows;
                    return sendJson(res, { columns, rows: sanitizedRows, total: Number(cnt?.c || 0), page, limit });
                }

                if (method === 'POST') {
                    const b = await readJsonBody(req);
                    const cols = columns.filter(c => !c.pk && c.name !== 'password_hash' && Object.prototype.hasOwnProperty.call(b, c.name) && b[c.name] !== '');
                    if (cols.length === 0) return sendJson(res, { error: 'Provide at least one column value.' }, 400);
                    const names = cols.map(c => c.name);
                    const quotedNames = names.map(n => `"${n}"`);
                    const placeholders = names.map(() => '?').join(', ');
                    const vals = names.map(n => b[n]);
                    const r = await db.run(`INSERT INTO ${tbl} (${quotedNames.join(', ')}) VALUES (${placeholders})`, vals);
                    return sendJson(res, { ok: true, id: r.lastInsertRowid }, 201);
                }
            }
        }

        return sendJson(res, { error: 'API route not found' }, 404);
    }

    // ---------------------------------------------------------------------
    // Protected Web Pages (RBAC Enforcement + Active Project Context)
    // ---------------------------------------------------------------------
    if (!authUser) {
        if (pathname === '/driver/pwa' || pathname.startsWith('/driver/')) {
            return redirect(res, '/driver/login');
        }
        const nextUrl = encodeURIComponent(pathname + (url.search || ''));
        return redirect(res, `/login?next=${nextUrl}`);
    }

    const pageProjectCtx = await resolveActiveProject(req, url, authUser);

    // Driver PWA Route
    if (pathname === '/driver/pwa') {
        return sendHtml(res, renderView('driver/pwa.blade.php', {}, authUser, pageProjectCtx));
    }

    // Auto-redirect Field Drivers away from Admin Web Portal to /driver/pwa
    if (isDriverRole(authUser.role)) {
        return redirect(res, '/driver/pwa');
    }

    // School-First PDF Collage Master List (/reports/pdf-collage)
    if (pathname === '/reports/pdf-collage' || pathname === '/reports/pdf-collage/') {
        if (!hasPermission(authUser, 'export_reports')) {
            return sendForbiddenPage(res, authUser, pageProjectCtx, 'export_reports', 'PDF Collage Reports');
        }
        return sendHtml(res, renderView('reports/pdf-collage-list.blade.php', {}, authUser, pageProjectCtx));
    }

    // Users & Roles Administration Screen (manage_users permission)
    if (pathname === '/admin/users') {
        if (!hasPermission(authUser, 'manage_users')) {
            return sendForbiddenPage(res, authUser, pageProjectCtx, 'manage_users', 'Users & Role Management');
        }
        return sendHtml(res, renderView('admin/users.blade.php', {}, authUser, pageProjectCtx));
    }

    // Standard Admin Portal Views (Granular Permission Enforcement)
    if (pathname === '/' || pathname === '/dashboard') {
        if (!hasPermission(authUser, 'view_dashboard')) {
            return sendForbiddenPage(res, authUser, pageProjectCtx, 'view_dashboard', 'Dashboard & Analytics');
        }
        return sendHtml(res, renderView('dashboard/index.blade.php', {}, authUser, pageProjectCtx));
    }
    if (pathname === '/messages' || pathname.startsWith('/messages/')) {
        if (!hasPermission(authUser, 'view_messages')) {
            return sendForbiddenPage(res, authUser, pageProjectCtx, 'view_messages', 'Operations Chat & Priority Alerts');
        }
        return sendHtml(res, renderView('messages/index.blade.php', {}, authUser, pageProjectCtx));
    }
    if (pathname === '/routes' || pathname.startsWith('/routes/')) {
        if (!hasPermission(authUser, 'manage_routes')) {
            return sendForbiddenPage(res, authUser, pageProjectCtx, 'manage_routes', 'Route Planner & School Assignment');
        }
        return sendHtml(res, renderView('routes/index.blade.php', {}, authUser, pageProjectCtx));
    }
    if (pathname === '/tracking' || pathname.startsWith('/tracking/')) {
        if (!hasAnyPermission(authUser, ['view_dashboard', 'manage_vehicles'])) {
            return sendForbiddenPage(res, authUser, pageProjectCtx, ['view_dashboard', 'manage_vehicles'], 'Live Fleet Tracking');
        }
        return sendHtml(res, renderView('tracking/index.blade.php', {}, authUser, pageProjectCtx));
    }
    if (pathname === '/shipments' || pathname.startsWith('/shipments/')) {
        if (!hasPermission(authUser, 'manage_shipments')) {
            return sendForbiddenPage(res, authUser, pageProjectCtx, 'manage_shipments', 'Shipments & Dispatch');
        }
        return sendHtml(res, renderView('shipments/index.blade.php', {}, authUser, pageProjectCtx));
    }
    if (pathname === '/schools' || pathname.startsWith('/schools/')) {
        if (!hasAnyPermission(authUser, ['view_dashboard', 'manage_routes', 'manage_shipments'])) {
            return sendForbiddenPage(res, authUser, pageProjectCtx, ['view_dashboard', 'manage_routes', 'manage_shipments'], 'School Directory');
        }
        return sendHtml(res, renderView('schools/index.blade.php', {}, authUser, pageProjectCtx));
    }
    if (pathname === '/pod-audit' || pathname.startsWith('/pod-audit/') || pathname === '/admin/pod-audit' || pathname.startsWith('/admin/pod-audit/')) {
        if (!hasPermission(authUser, 'view_pod_audit')) {
            return sendForbiddenPage(res, authUser, pageProjectCtx, 'view_pod_audit', 'POD Photo Audit');
        }
        return sendHtml(res, renderView('pod-audit/index.blade.php', {}, authUser, pageProjectCtx));
    }
    if (pathname === '/photo-archive' || pathname === '/admin/photo-archive' || pathname.startsWith('/admin/photo-archive/')) {
        if (!hasPermission(authUser, 'view_pod_audit')) {
            return sendForbiddenPage(res, authUser, pageProjectCtx, 'view_pod_audit', 'POD Photo Archive');
        }
        return sendHtml(res, renderView('pod-audit/archive.blade.php', {}, authUser, pageProjectCtx));
    }
    if (pathname === '/iar-custody' || pathname.startsWith('/iar-custody/')) {
        if (!hasAnyPermission(authUser, ['view_pod_audit', 'manage_shipments'])) {
            return sendForbiddenPage(res, authUser, pageProjectCtx, ['view_pod_audit', 'manage_shipments'], 'IAR Chain-of-Custody');
        }
        return sendHtml(res, renderView('iar-custody/index.blade.php', {}, authUser, pageProjectCtx));
    }
    if (pathname === '/fleet' || pathname === '/vehicles' || pathname.startsWith('/vehicles/')) {
        if (!hasPermission(authUser, 'manage_vehicles')) {
            return sendForbiddenPage(res, authUser, pageProjectCtx, 'manage_vehicles', 'Fleet Vehicles');
        }
        return sendHtml(res, renderView('fleet/index.blade.php', {}, authUser, pageProjectCtx));
    }
    if (pathname === '/maintenance' || pathname.startsWith('/maintenance/')) {
        if (!hasPermission(authUser, 'manage_vehicles')) {
            return sendForbiddenPage(res, authUser, pageProjectCtx, 'manage_vehicles', 'Fleet Maintenance');
        }
        return sendHtml(res, renderView('fleet/maintenance.blade.php', {}, authUser, pageProjectCtx));
    }
    const driverManifestMatch = pathname.match(/^\/drivers\/(\d+)\/shipments$/);
    if (driverManifestMatch) {
        if (!hasAnyPermission(authUser, ['manage_vehicles', 'manage_routes', 'manage_shipments'])) {
            return sendForbiddenPage(res, authUser, pageProjectCtx, ['manage_vehicles', 'manage_routes', 'manage_shipments'], 'Driver Manifest');
        }
        return sendHtml(res, renderView('fleet/driver-shipments.blade.php', { driverId: driverManifestMatch[1] }, authUser, pageProjectCtx));
    }
    if (pathname === '/drivers' || pathname.startsWith('/drivers/')) {
        if (!hasAnyPermission(authUser, ['manage_vehicles', 'manage_routes', 'manage_shipments'])) {
            return sendForbiddenPage(res, authUser, pageProjectCtx, ['manage_vehicles', 'manage_routes', 'manage_shipments'], 'Drivers Roster');
        }
        return sendHtml(res, renderView('fleet/drivers.blade.php', {}, authUser, pageProjectCtx));
    }

    sendHtml(res, '<h1>404 Not Found</h1><p><a href="/dashboard">Return to Dashboard</a></p>', 404);
}

// =========================================================================
// Boot Sequence
// =========================================================================
async function bootstrap() {
    console.log('=================================================================');
    console.log('🚀 Bootstrapping GKE Logistics Hub v3.0 (Multi-Project & Dynamic Regions)');
    await db.initSchema();
    const smeProjectId = await db.seedDefaultProjects();
    ensureMockPodPhotos();
    await db.seedDefaultUsers();

    // Auto-import deped_schools.xlsx into SME 2 workspace (project #1)
    const smeSchoolCount = Number((await db.get('SELECT COUNT(*) as c FROM schools WHERE project_id = ?', [smeProjectId]))?.c || 0);
    const smeChecklistCount = Number((await db.get('SELECT COUNT(*) as c FROM item_checklists WHERE project_id = ?', [smeProjectId]))?.c || 0);
    if (smeSchoolCount === 0 || smeChecklistCount === 0) {
        const excelPath = locateDefaultExcel();
        if (excelPath) {
            console.log(`📊 Auto-importing DepEd SME 2 Masterlist into project #${smeProjectId} from: ${excelPath}`);
            const stats = await importWorkbookBuffer(excelPath, smeProjectId);
            console.log(`✅ Imported ${stats.schoolsUpserted} schools across ${stats.detectedRegions.length} regions, ${stats.regionalStatusesParsed} regional statuses, ${stats.checklistItemsImported} checklist items in ${stats.elapsedMs}ms!`);
        } else {
            console.warn('⚠️ deped_schools.xlsx not found locally; upload via Web Admin portal.');
        }
    } else {
        console.log(`✅ SME 2 Workspace (#${smeProjectId}) populated with ${smeSchoolCount.toLocaleString()} DepEd schools & ${smeChecklistCount} checklist items.`);
    }

    // Sync updatedSME.pdf regional delivery statuses, remarks & authorization columns into SME 2 if not yet applied
    const doneCount = Number((await db.get("SELECT COUNT(*) as c FROM schools WHERE project_id = ? AND delivery_status IN ('Done','Delivered','Completed')", [smeProjectId]))?.c || 0);
    const authCount = Number((await db.get("SELECT COUNT(*) as c FROM schools WHERE project_id = ? AND COALESCE(\"authorization\",'') != ''", [smeProjectId]))?.c || 0);
    if (doneCount < 1000 || authCount < 20) {
        const smeStats = await syncUpdatedSmeJson(smeProjectId);
        console.log(`✅ Synced updatedSME.pdf snapshot into SME 2: ${smeStats.synced} updated, ${smeStats.inserted} inserted.`);
    }

    await db.backfillLegacyLotAllocations(smeProjectId);
    await db.seedOperationalDemoData(smeProjectId);

    const allProjects = await getProjectsWithStats(null);
    for (const proj of allProjects) {
        await db.syncProjectRegionsJson(proj.id);
        await db.ensureProjectChatChannels(proj.id);
    }
    console.log(`📁 Active Workspaces (${allProjects.length}): ${allProjects.map(p => `${p.code} (${p.school_count} schools)`).join(' | ')}`);

    const server = http.createServer((req, res) => {
        handleRequest(req, res).catch(err => {
            const status = Number(err?.statusCode) >= 400 && Number(err?.statusCode) < 600 ? Number(err.statusCode) : 500;
            if (status >= 500) {
                console.error('[Server Error]', err);
            }
            if (!res.headersSent) {
                const safeMsg = status < 500 ? (err?.message || 'Bad Request') : 'Internal Server Error';
                sendJson(res, { error: safeMsg }, status);
            }
        });
    });

    const publicBaseUrl = (process.env.RENDER_EXTERNAL_URL || `http://127.0.0.1:${PORT}`).replace(/\/+$/, '');
    server.listen(PORT, HOST, () => {
        console.log(`=================================================================`);
        console.log(`✅ GKE Logistics Hub Running on ${publicBaseUrl} (bind ${HOST}:${PORT})`);
        console.log(`🔐 Role-Based Login:   ${publicBaseUrl}/login`);
        console.log(`📊 Multi-Region Dash:  ${publicBaseUrl}/dashboard`);
        console.log(`👥 Users & Cloud DB:   ${publicBaseUrl}/admin/users`);
        console.log(`🗺️  OSRM Route Planner: ${publicBaseUrl}/routes`);
        console.log(`📱 Field Driver PWA:   ${publicBaseUrl}/driver/pwa`);
        console.log(`📄 2-Page PDF Collage: ${publicBaseUrl}/reports/pdf-collage/1`);
        console.log(`🩺 Health Check:       ${publicBaseUrl}/health`);
        console.log(`🗄️  Database Engine:    ${db.connectionInfo}`);
        console.log(`=================================================================`);
    });

    // Graceful Shutdown (SIGTERM / SIGINT) — drain HTTP server, SSE streams & DB connections cleanly
    let shuttingDown = false;
    const gracefulShutdown = async (signal) => {
        if (shuttingDown) return;
        shuttingDown = true;
        console.log(`\n[Shutdown] Received ${signal} — closing HTTP server and database connections...`);

        const forceTimer = setTimeout(() => {
            console.error('[Shutdown] Forced exit after 10s grace period.');
            process.exit(1);
        }, 10000);
        if (typeof forceTimer.unref === 'function') forceTimer.unref();

        try {
            // Close active SSE chat streams so server.close() finishes promptly
            for (const client of chatSseClients) {
                try { client.res.end(); } catch (_) {}
                chatSseClients.delete(client);
            }
            await new Promise((resolve) => {
                server.close(() => resolve());
            });
            await db.close();
            clearTimeout(forceTimer);
            console.log('[Shutdown] HTTP server and database connections closed cleanly.');
            process.exit(0);
        } catch (err) {
            console.error('[Shutdown] Error during graceful shutdown:', err?.message || err);
            process.exit(1);
        }
    };

    process.on('SIGTERM', () => gracefulShutdown('SIGTERM'));
    process.on('SIGINT', () => gracefulShutdown('SIGINT'));
}

bootstrap().catch(err => {
    console.error('Fatal startup error:', err);
    process.exit(1);
});
