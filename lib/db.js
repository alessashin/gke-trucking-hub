/**
 * GKE Logistics Hub - Cloud-Ready Database Abstraction Layer
 * Supports PostgreSQL (Render/Railway/Supabase/Aiven), MySQL (Railway/Aiven/PlanetScale)
 * via process.env.DATABASE_URL, with automatic local SQLite fallback via node:sqlite.
 */

import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';
import { DatabaseSync } from 'node:sqlite';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const ROOT_DIR = path.resolve(__dirname, '..');

// Load .env values into process.env if not already set
function loadEnvFile() {
    const envPath = path.join(ROOT_DIR, '.env');
    if (!fs.existsSync(envPath)) return;
    const lines = fs.readFileSync(envPath, 'utf8').split(/\r?\n/);
    for (const rawLine of lines) {
        const line = rawLine.trim();
        if (!line || line.startsWith('#')) continue;
        const idx = line.indexOf('=');
        if (idx === -1) continue;
        const key = line.slice(0, idx).trim();
        let val = line.slice(idx + 1).trim();
        if ((val.startsWith('"') && val.endsWith('"')) || (val.startsWith("'") && val.endsWith("'"))) {
            val = val.slice(1, -1);
        }
        if (process.env[key] === undefined) {
            process.env[key] = val;
        }
    }
}
loadEnvFile();

export function sortRegionNames(regions = []) {
    return [...new Set(regions.filter(Boolean).map(r => String(r).trim()).filter(Boolean))]
        .sort((a, b) => a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' }));
}

export function normalizeRegionName(raw) {
    if (!raw) return '';
    const r = String(raw).trim().replace(/\s+/g, ' ');
    if (!r) return '';
    // Normalize exact casing/spacing variants of standard labels while preserving all custom region/zone/tab names verbatim
    if (/^ncr$/i.test(r)) return 'NCR';
    if (/^car$/i.test(r)) return 'CAR';
    if (/^(caraga|caraga\s+region)$/i.test(r)) return 'CARAGA Region';
    if (/^barmm$/i.test(r)) return 'BARMM';
    if (/^mimaropa$/i.test(r)) return 'MIMAROPA';
    const romanMatch = r.match(/^region\s+(i|ii|iii|iv-a|iv-b|v|vi|vii|viii|ix|x|xi|xii|xiii)$/i);
    if (romanMatch) return `Region ${romanMatch[1].toUpperCase()}`;
    const numMap = { '1': 'I', '2': 'II', '3': 'III', '4A': 'IV-A', '4-A': 'IV-A', '4B': 'IV-B', '4-B': 'IV-B', '5': 'V', '6': 'VI', '7': 'VII', '8': 'VIII', '9': 'IX', '10': 'X', '11': 'XI', '12': 'XII', '13': 'XIII' };
    const numMatch = r.match(/^region\s+(1[0-3]|[1-9]|4-?[ab])$/i);
    if (numMatch) {
        const key = numMatch[1].toUpperCase();
        if (numMap[key]) return key === '13' ? 'CARAGA Region' : `Region ${numMap[key]}`;
    }
    return r;
}

export function parseJsonSafe(raw, fallback) {
    if (raw === undefined || raw === null || raw === '') return fallback;
    if (typeof raw === 'object') return raw;
    try {
        return JSON.parse(String(raw));
    } catch (_) {
        return fallback;
    }
}

export function normalizeLotKey(raw) {
    const s = String(raw || '').replace(/\r?\n/g, ' ').replace(/\s+/g, ' ').trim();
    if (!s) return '';
    // Normalize common patterns like "Lot #1", "LOT NO. 2", "Package A", "Pkg #3", "Item 4", "Set A", "Bundle 2", "Kit 1", "Box 3"
    const m = s.match(/^(lot|package|pkg|item|set|bundle|kit|box)\s*(?:no\.?|number|#)?\s*([a-z0-9][a-z0-9-]*)/i);
    if (m) {
        const prefix = m[1].toUpperCase();
        const code = m[2].toUpperCase();
        return `${prefix} ${code}`;
    }
    return s.toUpperCase();
}

export function sortLotKeys(keys = []) {
    return [...new Set(keys.filter(Boolean).map(k => String(k).trim()).filter(Boolean))].sort((a, b) => {
        const ma = a.match(/^([A-Z]+)\s*(\d+)$/i);
        const mb = b.match(/^([A-Z]+)\s*(\d+)$/i);
        if (ma && mb && ma[1].toUpperCase() === mb[1].toUpperCase()) {
            return Number(ma[2]) - Number(mb[2]);
        }
        return a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' });
    });
}

export function formatDynamicAssignedLots(lotAllocations, fallbackLabel = '') {
    const alloc = parseJsonSafe(lotAllocations, {});
    const activeKeys = sortLotKeys(
        Object.entries(alloc || {})
            .filter(([, v]) => {
                if (typeof v === 'number') return v > 0;
                const s = String(v ?? '').trim();
                return s !== '' && s !== '0' && s.toLowerCase() !== 'none' && s.toLowerCase() !== 'n/a';
            })
            .map(([k]) => normalizeLotKey(k))
    );

    if (activeKeys.length === 0) {
        const fb = String(fallbackLabel || '').trim();
        return fb || 'NO LOTS ASSIGNED';
    }

    const allLots = activeKeys.every(k => /^LOT\s+/i.test(k));
    if (allLots) {
        const nums = activeKeys.map(k => k.replace(/^LOT\s+/i, '').trim());
        if (nums.length === 1) return `LOT NO. ${nums[0]}`;
        if (nums.length === 2) return `LOT NO. ${nums[0]} & ${nums[1]}`;
        return `LOT NO. ${nums.slice(0, -1).join(', ')} & ${nums[nums.length - 1]}`;
    }

    if (activeKeys.length === 1) return activeKeys[0];
    if (activeKeys.length === 2) return `${activeKeys[0]} & ${activeKeys[1]}`;
    return `${activeKeys.slice(0, -1).join(', ')} & ${activeKeys[activeKeys.length - 1]}`;
}

export function formatAssignedLots(school) {
    if (!school) return 'NO LOTS ASSIGNED';
    if (school.assigned_lots_label && String(school.assigned_lots_label).trim()) {
        return String(school.assigned_lots_label).trim();
    }
    const alloc = parseJsonSafe(school.lot_allocations, {});
    if (alloc && Object.keys(alloc).length > 0) {
        const formatted = formatDynamicAssignedLots(alloc, '');
        if (formatted && formatted !== 'NO LOTS ASSIGNED') return formatted;
    }
    // Legacy SME 2 fallback ONLY when school actually has lot2/9/11 carton/code data
    const legacyAlloc = {};
    if (Number(school.lot2_carton || 0) > 0 || (school.lot2_code && String(school.lot2_code).trim())) legacyAlloc['LOT 2'] = Number(school.lot2_carton || 1);
    if (Number(school.lot9_carton || 0) > 0 || (school.lot9_code && String(school.lot9_code).trim())) legacyAlloc['LOT 9'] = Number(school.lot9_carton || 1);
    if (Number(school.lot11_carton || 0) > 0 || (school.lot11_code && String(school.lot11_code).trim())) legacyAlloc['LOT 11'] = Number(school.lot11_carton || 1);
    if (Object.keys(legacyAlloc).length > 0) {
        return formatDynamicAssignedLots(legacyAlloc, '');
    }
    if (school.lot_no && String(school.lot_no).trim()) {
        return String(school.lot_no).trim().toUpperCase();
    }
    return 'NO LOTS ASSIGNED';
}

export function hashPassword(password) {
    const salt = crypto.randomBytes(16).toString('hex');
    const derived = crypto.scryptSync(String(password), salt, 64).toString('hex');
    return `scrypt$${salt}$${derived}`;
}

export function verifyPassword(password, storedHash) {
    if (!storedHash || !password) return false;
    if (!String(storedHash).startsWith('scrypt$')) return false;
    const parts = String(storedHash).split('$');
    if (parts.length !== 3) return false;
    const [, salt, hex] = parts;
    const derived = crypto.scryptSync(String(password), salt, 64);
    const expected = Buffer.from(hex, 'hex');
    if (derived.length !== expected.length) return false;
    return crypto.timingSafeEqual(derived, expected);
}

export const PERMISSION_DEFINITIONS = [
    { key: 'view_dashboard', label: 'View Dashboard & Analytics' },
    { key: 'manage_routes', label: 'Plan Routes & Assign Schools' },
    { key: 'manage_shipments', label: 'Manage Shipments' },
    { key: 'manage_vehicles', label: 'Manage Fleet Vehicles' },
    { key: 'view_pod_audit', label: 'View POD Audit & Photo Archive' },
    { key: 'export_reports', label: 'Download PDF Collages & ZIP Backups' },
    { key: 'view_messages', label: 'Access Messages & Priority Alerts' },
    { key: 'manage_users', label: 'Create/Edit Users & Roles' }
];

export const ALL_PERMISSION_KEYS = PERMISSION_DEFINITIONS.map(p => p.key);

export function getDefaultPermissionsForRole(role) {
    const low = String(role || '').trim().toLowerCase();
    if (low === 'super admin') {
        return Object.fromEntries(ALL_PERMISSION_KEYS.map(k => [k, true]));
    }
    if (low === 'driver' || low === 'field driver') {
        return {
            view_dashboard: false,
            manage_routes: false,
            manage_shipments: false,
            manage_vehicles: false,
            view_pod_audit: false,
            export_reports: false,
            view_messages: true,
            manage_users: false
        };
    }
    if (low === 'region coordinator' || low === 'warehouse supervisor') {
        return {
            view_dashboard: true,
            manage_routes: true,
            manage_shipments: true,
            manage_vehicles: true,
            view_pod_audit: true,
            export_reports: true,
            view_messages: true,
            manage_users: false
        };
    }
    return {
        view_dashboard: true,
        manage_routes: false,
        manage_shipments: false,
        manage_vehicles: false,
        view_pod_audit: false,
        export_reports: false,
        view_messages: true,
        manage_users: false
    };
}

export function resolveUserPermissions(userOrRaw, roleOverride = null) {
    const isUserObj = userOrRaw && typeof userOrRaw === 'object' && !Array.isArray(userOrRaw) && (
        Object.prototype.hasOwnProperty.call(userOrRaw, 'role') ||
        Object.prototype.hasOwnProperty.call(userOrRaw, 'permissions')
    );
    const role = roleOverride ?? (isUserObj ? userOrRaw.role : '');
    const raw = isUserObj ? userOrRaw.permissions : userOrRaw;

    if (String(role || '').trim().toLowerCase() === 'super admin') {
        return Object.fromEntries(ALL_PERMISSION_KEYS.map(k => [k, true]));
    }

    const defaults = getDefaultPermissionsForRole(role);
    if (raw === null || raw === undefined || raw === '') {
        return defaults;
    }

    const parsed = typeof raw === 'string' ? parseJsonSafe(raw, null) : raw;
    if (!parsed || typeof parsed !== 'object') {
        return defaults;
    }

    if (Array.isArray(parsed)) {
        const set = new Set(parsed.map(k => String(k || '').trim()));
        return Object.fromEntries(ALL_PERMISSION_KEYS.map(k => [k, set.has(k)]));
    }

    const keys = Object.keys(parsed);
    if (keys.length === 0) {
        return defaults;
    }

    const out = {};
    for (const k of ALL_PERMISSION_KEYS) {
        out[k] = Object.prototype.hasOwnProperty.call(parsed, k) ? Boolean(parsed[k]) : false;
    }
    return out;
}

export function sanitizePermissionsForStorage(raw, role) {
    if (String(role || '').trim().toLowerCase() === 'super admin') {
        return Object.fromEntries(ALL_PERMISSION_KEYS.map(k => [k, true]));
    }
    if (raw === null || raw === undefined || raw === '') {
        return null;
    }
    const parsed = typeof raw === 'string' ? parseJsonSafe(raw, null) : raw;
    if (!parsed || typeof parsed !== 'object') {
        return null;
    }
    if (Array.isArray(parsed)) {
        const set = new Set(parsed.map(k => String(k || '').trim()));
        return Object.fromEntries(ALL_PERMISSION_KEYS.map(k => [k, set.has(k)]));
    }
    const out = {};
    for (const k of ALL_PERMISSION_KEYS) {
        out[k] = Boolean(parsed[k]);
    }
    return out;
}

export function hasPermission(user, permKey) {
    if (!user) return false;
    if (String(user.role || '').trim().toLowerCase() === 'super admin') return true;
    const perms = resolveUserPermissions(user);
    return Boolean(perms[permKey]);
}

export function hasAnyPermission(user, permKeys = []) {
    if (!user) return false;
    if (String(user.role || '').trim().toLowerCase() === 'super admin') return true;
    const perms = resolveUserPermissions(user);
    return permKeys.some(k => Boolean(perms[k]));
}

export function countGrantedPermissions(perms) {
    if (!perms || typeof perms !== 'object') return 0;
    return ALL_PERMISSION_KEYS.reduce((acc, k) => acc + (perms[k] ? 1 : 0), 0);
}

export function formatUserRoleBadge(u) {
    if (!u) return 'Staff';
    const customTitle = String(u.role_title || '').trim();
    const role = String(u.role || '').trim();
    const low = role.toLowerCase();
    if (customTitle) {
        if (low === 'field driver' || low === 'driver') {
            const plate = String(u.truck_plate || '').split('(')[0].trim();
            return plate ? `${customTitle} • ${plate}` : customTitle;
        }
        return customTitle;
    }
    if (low === 'super admin') return 'Super Admin';
    if (low === 'region coordinator') {
        const reg = u.assigned_region && u.assigned_region !== 'All Regions' ? u.assigned_region : 'HQ';
        return `${reg} Coord`;
    }
    if (low === 'warehouse supervisor') return 'Warehouse Supv';
    if (low === 'field driver' || low === 'driver') {
        const plate = String(u.truck_plate || '').split('(')[0].trim();
        return plate ? `Driver • ${plate}` : 'Field Driver';
    }
    return role || 'Staff';
}

// Allowed tables for DB Explorer/Editor (prevents arbitrary SQL injection on table names)
export const ALLOWED_TABLES = [
    'projects',
    'users',
    'vehicles',
    'maintenance_logs',
    'schools',
    'item_checklists',
    'shipments',
    'deliveries',
    'pod_photos',
    'iar_documents',
    'routes',
    'route_stops',
    'messages',
    'chat_channels',
    'chat_messages',
    'field_delays'
];

class CloudReadyDB {
    constructor() {
        this.dialect = 'sqlite';
        this.connectionInfo = 'SQLite Local Fallback (database/database.sqlite)';
        this.sqlite = null;
        this.pgPool = null;
        this.mysqlPool = null;
        this.initialized = false;
    }

    async connect() {
        if (this.initialized) return;
        const dbUrl = (process.env.DATABASE_URL || '').trim();

        if (dbUrl && (dbUrl.startsWith('postgres://') || dbUrl.startsWith('postgresql://'))) {
            if (dbUrl.includes('[YOUR-DATABASE-PASSWORD]') || dbUrl.includes('[YOUR-PASSWORD]')) {
                console.warn('[DB] DATABASE_URL still contains the [YOUR-DATABASE-PASSWORD] placeholder. Replace it in .env with your actual Supabase DB password to connect to PostgreSQL.');
            } else {
                try {
                    const pgModule = await import('pg');
                    const Pool = pgModule.default?.Pool || pgModule.Pool;
                    const useSsl = !dbUrl.includes('localhost') && !dbUrl.includes('127.0.0.1');
                    this.pgPool = new Pool({
                        connectionString: dbUrl,
                        ssl: useSsl ? { rejectUnauthorized: false } : false,
                        max: Number(process.env.PG_POOL_MAX || 10),
                        idleTimeoutMillis: 30000,
                        connectionTimeoutMillis: 15000,
                        keepAlive: true
                    });
                    // Guard against idle cloud DB pooler disconnects crashing the Node process
                    this.pgPool.on('error', (poolErr) => {
                        console.error('[DB] PostgreSQL pool idle client error (handled):', poolErr?.message || poolErr);
                    });
                    await this.pgPool.query('SELECT 1');
                    this.dialect = 'postgres';
                    this.connectionInfo = `PostgreSQL Cloud (${new URL(dbUrl).hostname})`;
                    this.initialized = true;
                    console.log(`[DB] Connected to ${this.connectionInfo}`);
                    return;
                } catch (err) {
                    if (this.pgPool) {
                        await this.pgPool.end().catch(() => {});
                        this.pgPool = null;
                    }
                    console.warn(`[DB] PostgreSQL connection failed (${err.message}), falling back to local SQLite...`);
                }
            }
        } else if (dbUrl && (dbUrl.startsWith('mysql://') || dbUrl.startsWith('mysql2://'))) {
            try {
                const mysqlModule = await import('mysql2/promise');
                const mysql = mysqlModule.default || mysqlModule;
                const normalizedUrl = dbUrl.replace(/^mysql2:\/\//, 'mysql://');
                this.mysqlPool = mysql.createPool(normalizedUrl);
                await this.mysqlPool.query('SELECT 1');
                this.dialect = 'mysql';
                this.connectionInfo = `MySQL Cloud (${new URL(normalizedUrl).hostname})`;
                this.initialized = true;
                console.log(`[DB] Connected to ${this.connectionInfo}`);
                return;
            } catch (err) {
                console.warn(`[DB] MySQL connection failed (${err.message}), falling back to local SQLite...`);
            }
        }

        // Local SQLite fallback
        const dbDir = path.join(ROOT_DIR, 'database');
        if (!fs.existsSync(dbDir)) fs.mkdirSync(dbDir, { recursive: true });
        const dbFile = path.join(dbDir, 'database.sqlite');
        this.sqlite = new DatabaseSync(dbFile);
        this.sqlite.exec('PRAGMA journal_mode = WAL; PRAGMA synchronous = NORMAL;');
        this.dialect = 'sqlite';
        this.connectionInfo = 'SQLite Local Fallback (database/database.sqlite)';
        this.initialized = true;
        console.log(`[DB] Connected to ${this.connectionInfo}`);
    }

    translateSql(sql) {
        if (this.dialect !== 'postgres') return sql;
        let idx = 0;
        let inSingleQuote = false;
        let out = '';
        for (let i = 0; i < sql.length; i++) {
            const ch = sql[i];
            if (ch === "'") {
                if (inSingleQuote && sql[i + 1] === "'") {
                    out += "''";
                    i++;
                    continue;
                }
                inSingleQuote = !inSingleQuote;
                out += ch;
            } else if (ch === '?' && !inSingleQuote) {
                out += `$${++idx}`;
            } else {
                out += ch;
            }
        }
        return out;
    }

    async query(sql, params = []) {
        await this.connect();
        if (this.dialect === 'sqlite') {
            return this.sqlite.prepare(sql).all(...params);
        }
        if (this.dialect === 'postgres') {
            const res = await this.pgPool.query(this.translateSql(sql), params);
            return res.rows;
        }
        if (this.dialect === 'mysql') {
            const [rows] = await this.mysqlPool.execute(sql, params);
            return rows;
        }
        return [];
    }

    async get(sql, params = []) {
        await this.connect();
        if (this.dialect === 'sqlite') {
            return this.sqlite.prepare(sql).get(...params) || null;
        }
        const rows = await this.query(sql, params);
        return rows[0] || null;
    }

    async run(sql, params = []) {
        await this.connect();
        if (this.dialect === 'sqlite') {
            const info = this.sqlite.prepare(sql).run(...params);
            return { lastInsertRowid: Number(info.lastInsertRowid || 0), changes: Number(info.changes || 0) };
        }
        if (this.dialect === 'postgres') {
            const isInsert = /^\s*INSERT\s+/i.test(sql) && !/RETURNING\s+/i.test(sql);
            const finalSql = isInsert ? `${this.translateSql(sql)} RETURNING id` : this.translateSql(sql);
            try {
                const res = await this.pgPool.query(finalSql, params);
                return { lastInsertRowid: res.rows?.[0]?.id || 0, changes: res.rowCount || 0 };
            } catch (e) {
                if (isInsert) {
                    const res = await this.pgPool.query(this.translateSql(sql), params);
                    return { lastInsertRowid: 0, changes: res.rowCount || 0 };
                }
                throw e;
            }
        }
        if (this.dialect === 'mysql') {
            const [result] = await this.mysqlPool.execute(sql, params);
            return { lastInsertRowid: result.insertId || 0, changes: result.affectedRows || 0 };
        }
        return { lastInsertRowid: 0, changes: 0 };
    }

    async exec(sql) {
        await this.connect();
        if (this.dialect === 'sqlite') {
            this.sqlite.exec(sql);
            return;
        }
        const statements = sql.split(';').map(s => s.trim()).filter(Boolean);
        for (const stmt of statements) {
            if (this.dialect === 'postgres') {
                await this.pgPool.query(stmt);
            } else if (this.dialect === 'mysql') {
                await this.mysqlPool.query(stmt);
            }
        }
    }

    async initSchema() {
        await this.connect();
        const pk = this.dialect === 'postgres'
            ? 'SERIAL PRIMARY KEY'
            : this.dialect === 'mysql'
                ? 'INT AUTO_INCREMENT PRIMARY KEY'
                : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        const txt = this.dialect === 'mysql' ? 'VARCHAR(255)' : 'TEXT';
        const longTxt = 'TEXT';
        const blobTxt = this.dialect === 'mysql' ? 'LONGTEXT' : 'TEXT';
        const jsonbType = this.dialect === 'postgres' ? 'JSONB' : (this.dialect === 'mysql' ? 'JSON' : 'TEXT');
        const tsType = this.dialect === 'postgres' ? 'TIMESTAMPTZ' : (this.dialect === 'mysql' ? 'DATETIME' : 'TEXT');

        const ddl = [
            `CREATE TABLE IF NOT EXISTS projects (
                id ${pk},
                code ${txt} UNIQUE NOT NULL,
                name ${longTxt} NOT NULL,
                client_name ${longTxt} NOT NULL DEFAULT 'Department of Education (DepEd)',
                contract_no ${longTxt} DEFAULT '',
                cargo_type ${txt} DEFAULT 'Educational Equipment',
                lot_schema ${longTxt} DEFAULT '[]',
                regions_json ${longTxt} DEFAULT '[]',
                description ${longTxt} DEFAULT '',
                quotation_date DATE,
                transaction_date DATE,
                target_completion_date DATE,
                status ${txt} NOT NULL DEFAULT 'Active',
                created_at ${txt}
            )`,
            `CREATE TABLE IF NOT EXISTS users (
                id ${pk},
                name ${txt} NOT NULL,
                email ${txt} UNIQUE NOT NULL,
                password_hash ${longTxt},
                role ${txt} NOT NULL DEFAULT 'Field Driver',
                role_title ${txt},
                permissions ${jsonbType},
                project_id INTEGER DEFAULT 1,
                allowed_projects ${txt} DEFAULT 'ALL',
                assigned_region ${txt} DEFAULT 'All Regions',
                phone ${txt},
                license_no ${txt},
                license_expiry ${txt},
                years_exp INTEGER DEFAULT 5,
                rating DOUBLE PRECISION DEFAULT 4.8,
                total_trips INTEGER DEFAULT 0,
                home_base ${txt},
                assigned_vehicle_id INTEGER,
                truck_plate ${txt},
                status ${txt} DEFAULT 'Active',
                last_login_at ${txt},
                last_seen_at ${txt},
                created_at ${txt}
            )`,
            `CREATE TABLE IF NOT EXISTS sessions (
                token ${txt} PRIMARY KEY,
                user_id INTEGER NOT NULL,
                active_project_id INTEGER DEFAULT 1,
                expires_at ${txt} NOT NULL,
                created_at ${txt} NOT NULL
            )`,
            `CREATE TABLE IF NOT EXISTS schools (
                id ${pk},
                project_id INTEGER NOT NULL DEFAULT 1,
                school_id ${txt} NOT NULL,
                school_name ${longTxt} NOT NULL,
                region ${txt} NOT NULL,
                division ${txt} NOT NULL,
                municipality ${txt} NOT NULL,
                barangay ${txt} DEFAULT 'Poblacion',
                complete_address ${longTxt} NOT NULL,
                latitude DOUBLE PRECISION NOT NULL DEFAULT 10.3157,
                longitude DOUBLE PRECISION NOT NULL DEFAULT 123.8854,
                altitude_m DOUBLE PRECISION DEFAULT 0.0,
                contract_no ${longTxt},
                lot_no ${txt},
                contact_person ${longTxt},
                contact_position ${txt},
                contact_number ${txt},
                contact_email ${txt},
                lot2_code ${longTxt},
                lot2_carton INTEGER DEFAULT 0,
                lot2_cbm DOUBLE PRECISION DEFAULT 0,
                lot2_vol_wt DOUBLE PRECISION DEFAULT 0,
                lot2_gross_wt DOUBLE PRECISION DEFAULT 0,
                lot9_code ${longTxt},
                lot9_carton INTEGER DEFAULT 0,
                lot9_cbm DOUBLE PRECISION DEFAULT 0,
                lot9_vol_wt DOUBLE PRECISION DEFAULT 0,
                lot9_gross_wt DOUBLE PRECISION DEFAULT 0,
                lot11_code ${longTxt},
                lot11_carton INTEGER DEFAULT 0,
                lot11_cbm DOUBLE PRECISION DEFAULT 0,
                lot11_vol_wt DOUBLE PRECISION DEFAULT 0,
                lot11_gross_wt DOUBLE PRECISION DEFAULT 0,
                lot_allocations ${longTxt} DEFAULT '{}',
                assigned_lots_label ${longTxt} DEFAULT '',
                total_cartons INTEGER DEFAULT 0,
                warehouse ${txt},
                delivery_status ${txt} DEFAULT 'Pending',
                received_by ${longTxt},
                date_received ${txt},
                received_position ${txt},
                received_contact ${txt},
                lot2_auth ${txt},
                lot7_auth ${txt},
                lot9_auth ${txt},
                lot11_auth ${txt},
                remarks ${longTxt},
                "authorization" ${longTxt},
                in_target_region INTEGER DEFAULT 1,
                pin_verified INTEGER DEFAULT 0,
                UNIQUE(project_id, school_id)
            )`,
            `CREATE TABLE IF NOT EXISTS item_checklists (
                id ${pk},
                project_id INTEGER NOT NULL DEFAULT 1,
                source_sheet ${txt},
                lot_no ${txt} NOT NULL,
                item_no ${txt},
                key_stage ${txt},
                item_name ${longTxt} NOT NULL,
                unit ${txt},
                qty_g1_g3 INTEGER DEFAULT 0,
                qty_g4_g6 INTEGER DEFAULT 0,
                qty_shs_core INTEGER DEFAULT 0,
                qty_shs_stem INTEGER DEFAULT 0,
                total_qty INTEGER DEFAULT 0,
                pcs_per_inner_box INTEGER DEFAULT 0,
                inner_box_qty INTEGER DEFAULT 0,
                total_carton INTEGER DEFAULT 0,
                dimensions_cm ${txt},
                cbm_per_carton DOUBLE PRECISION DEFAULT 0,
                total_cbm DOUBLE PRECISION DEFAULT 0,
                vol_wt_per_carton DOUBLE PRECISION DEFAULT 0,
                total_vol_wt DOUBLE PRECISION DEFAULT 0,
                gross_wt_kg DOUBLE PRECISION DEFAULT 0,
                total_gross_wt_kg DOUBLE PRECISION DEFAULT 0,
                remarks ${longTxt}
            )`,
            `CREATE TABLE IF NOT EXISTS shipments (
                id ${pk},
                project_id INTEGER NOT NULL DEFAULT 1,
                tracking_number ${txt} UNIQUE NOT NULL,
                batch_number ${txt} NOT NULL,
                contract_no ${longTxt} NOT NULL,
                lot_no ${txt} NOT NULL,
                supplier_consignor ${longTxt} NOT NULL,
                driver_id INTEGER,
                driver_name ${txt} NOT NULL,
                vehicle_id INTEGER,
                vehicle_plate ${txt} NOT NULL,
                region ${txt},
                total_cartons INTEGER DEFAULT 0,
                origin_hub ${longTxt} NOT NULL,
                status ${txt} NOT NULL,
                dispatch_date ${txt} NOT NULL,
                estimated_completion ${txt} NOT NULL,
                quotation_date DATE,
                transaction_date DATE,
                target_completion_date DATE,
                delivered_at ${tsType},
                paper_turnover_date ${tsType},
                paper_turnover_status ${txt} DEFAULT 'Pending Hardcopy',
                remarks ${longTxt}
            )`,
            `CREATE TABLE IF NOT EXISTS deliveries (
                id ${pk},
                project_id INTEGER NOT NULL DEFAULT 1,
                shipment_id INTEGER,
                school_id INTEGER,
                driver_id INTEGER,
                stop_order INTEGER,
                cargo_description ${longTxt},
                delivery_status ${txt},
                arrived_at ${txt},
                delivered_at ${txt},
                paper_turnover_date ${tsType},
                paper_turnover_status ${txt} DEFAULT 'Pending Hardcopy',
                updated_at ${tsType},
                recipient_name ${longTxt},
                recipient_designation ${txt},
                recipient_contact ${txt},
                total_cartons INTEGER DEFAULT 0,
                status_details ${longTxt},
                rejection_remarks ${longTxt},
                signature_data ${blobTxt}
            )`,
            `CREATE TABLE IF NOT EXISTS pod_photos (
                id ${pk},
                project_id INTEGER NOT NULL DEFAULT 1,
                delivery_id INTEGER,
                section ${txt} NOT NULL DEFAULT 'delivery',
                slot_code ${txt} NOT NULL,
                slot_label ${longTxt} NOT NULL,
                watermarked_path ${blobTxt},
                capture_lat DOUBLE PRECISION,
                capture_lng DOUBLE PRECISION,
                altitude_msnm DOUBLE PRECISION,
                speed_kmh DOUBLE PRECISION,
                captured_at ${txt},
                audit_status ${txt} DEFAULT 'Approved',
                rejection_reason ${longTxt},
                original_sha256 ${txt},
                watermarked_sha256 ${txt},
                geofence_distance_m DOUBLE PRECISION,
                geofence_flagged INTEGER DEFAULT 0,
                time_drift_seconds DOUBLE PRECISION,
                time_drift_flagged INTEGER DEFAULT 0
            )`,
            `CREATE TABLE IF NOT EXISTS iar_documents (
                id ${pk},
                project_id INTEGER NOT NULL DEFAULT 1,
                delivery_id INTEGER,
                iar_number ${txt} UNIQUE NOT NULL,
                physical_barcode ${txt} UNIQUE NOT NULL,
                status ${txt} NOT NULL,
                inspection_status ${txt} DEFAULT 'Complete',
                inspector_1_name ${longTxt},
                inspector_2_name ${longTxt},
                custodian_name ${longTxt},
                current_holder_name ${longTxt} NOT NULL,
                current_location ${longTxt} NOT NULL,
                school_signed_date ${txt},
                remarks ${longTxt}
            )`,
            `CREATE TABLE IF NOT EXISTS routes (
                id ${pk},
                project_id INTEGER NOT NULL DEFAULT 1,
                name ${longTxt} NOT NULL,
                region ${txt} NOT NULL,
                driver_id INTEGER,
                truck_plate ${txt},
                status ${txt} DEFAULT 'Active',
                total_distance_km DOUBLE PRECISION DEFAULT 0,
                estimated_hours DOUBLE PRECISION DEFAULT 0,
                created_at ${txt}
            )`,
            `CREATE TABLE IF NOT EXISTS route_stops (
                id ${pk},
                route_id INTEGER,
                school_id INTEGER,
                stop_order INTEGER,
                status ${txt} DEFAULT 'Pending'
            )`,
            `CREATE TABLE IF NOT EXISTS messages (
                id ${pk},
                project_id INTEGER DEFAULT 1,
                sender_type ${txt} NOT NULL,
                sender_name ${txt} NOT NULL,
                sender_role ${txt},
                driver_id INTEGER,
                school_id INTEGER,
                region ${txt},
                message ${longTxt} NOT NULL,
                created_at ${txt} NOT NULL
            )`,
            `CREATE TABLE IF NOT EXISTS vehicles (
                id ${pk},
                truck_code ${txt} UNIQUE NOT NULL,
                plate_number ${txt} NOT NULL,
                truck_model ${txt} NOT NULL,
                vehicle_type ${txt} NOT NULL DEFAULT 'Wing Van',
                capacity_kg INTEGER DEFAULT 8000,
                current_mileage INTEGER DEFAULT 0,
                fuel_pct INTEGER DEFAULT 100,
                status ${txt} DEFAULT 'Active',
                assigned_driver_id INTEGER,
                assigned_driver_name ${txt},
                current_lat DOUBLE PRECISION DEFAULT 10.3157,
                current_lng DOUBLE PRECISION DEFAULT 123.8854,
                current_location ${longTxt} DEFAULT 'Cebu Central Logistics Hub',
                speed_kmh INTEGER DEFAULT 0,
                created_at ${txt}
            )`,
            `CREATE TABLE IF NOT EXISTS maintenance_logs (
                id ${pk},
                vehicle_id INTEGER NOT NULL,
                truck_code ${txt},
                service_type ${txt} NOT NULL,
                service_date ${txt} NOT NULL,
                mileage_at_service INTEGER DEFAULT 0,
                cost_php DOUBLE PRECISION DEFAULT 0,
                mechanic_shop ${longTxt},
                status ${txt} DEFAULT 'Scheduled',
                next_due_date ${txt},
                notes ${longTxt},
                created_at ${txt}
            )`,
            `CREATE TABLE IF NOT EXISTS chat_channels (
                id ${pk},
                project_id INTEGER NOT NULL DEFAULT 1,
                type ${txt} NOT NULL,
                region ${txt} DEFAULT '',
                name ${longTxt} NOT NULL,
                dm_key ${txt} DEFAULT '',
                created_at ${txt} NOT NULL
            )`,
            `CREATE TABLE IF NOT EXISTS chat_messages (
                id ${pk},
                channel_id INTEGER NOT NULL,
                sender_id INTEGER NOT NULL,
                recipient_id INTEGER,
                message ${longTxt} NOT NULL,
                attachment_url ${longTxt} DEFAULT '',
                is_read INTEGER DEFAULT 0,
                created_at ${txt} NOT NULL
            )`,
            `CREATE TABLE IF NOT EXISTS chat_channel_reads (
                id ${pk},
                channel_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                last_read_message_id INTEGER DEFAULT 0,
                updated_at ${txt} NOT NULL,
                UNIQUE(channel_id, user_id)
            )`,
            `CREATE TABLE IF NOT EXISTS field_delays (
                id ${pk},
                project_id INTEGER NOT NULL DEFAULT 1,
                school_id INTEGER,
                school_code ${txt} DEFAULT '',
                shipment_id INTEGER,
                driver_id INTEGER NOT NULL,
                category ${txt} NOT NULL,
                notes ${longTxt} DEFAULT '',
                latitude DOUBLE PRECISION,
                longitude DOUBLE PRECISION,
                reported_at ${txt} NOT NULL,
                status ${txt} DEFAULT 'Active',
                resolution_status ${txt} DEFAULT 'Open',
                backup_driver_id INTEGER,
                resolution_note ${longTxt} DEFAULT '',
                resolved_at ${txt},
                resolved_by INTEGER,
                resolution_notes ${longTxt} DEFAULT ''
            )`
        ];

        for (const stmt of ddl) {
            await this.run(stmt);
        }

        // Safely add missing columns on existing databases (schema evolution)
        if (this.dialect === 'sqlite') {
            await this.ensureSqliteColumns('projects', [
                ['cargo_type', "TEXT DEFAULT 'Educational Equipment'"],
                ['lot_schema', "TEXT DEFAULT '[]'"],
                ['regions_json', "TEXT DEFAULT '[]'"],
                ['quotation_date', 'DATE'],
                ['transaction_date', 'DATE'],
                ['target_completion_date', 'DATE']
            ]);
            await this.ensureSqliteColumns('users', [
                ['password_hash', 'TEXT'],
                ['role_title', 'TEXT'],
                ['permissions', 'TEXT'],
                ['project_id', 'INTEGER DEFAULT 1'],
                ['allowed_projects', "TEXT DEFAULT 'ALL'"],
                ['assigned_region', "TEXT DEFAULT 'All Regions'"],
                ['truck_plate', 'TEXT'],
                ['license_expiry', 'TEXT'],
                ['years_exp', 'INTEGER DEFAULT 5'],
                ['rating', 'REAL DEFAULT 4.8'],
                ['total_trips', 'INTEGER DEFAULT 0'],
                ['home_base', 'TEXT'],
                ['assigned_vehicle_id', 'INTEGER'],
                ['last_login_at', 'TEXT'],
                ['last_seen_at', 'TEXT'],
                ['created_at', 'TEXT']
            ]);
            await this.ensureSqliteColumns('sessions', [
                ['active_project_id', 'INTEGER DEFAULT 1']
            ]);
            await this.ensureSqliteColumns('shipments', [
                ['project_id', 'INTEGER DEFAULT 1'],
                ['driver_id', 'INTEGER'],
                ['vehicle_id', 'INTEGER'],
                ['region', 'TEXT'],
                ['total_cartons', 'INTEGER DEFAULT 0'],
                ['quotation_date', 'DATE'],
                ['transaction_date', 'DATE'],
                ['target_completion_date', 'DATE'],
                ['delivered_at', 'TEXT'],
                ['paper_turnover_date', 'TEXT'],
                ['paper_turnover_status', "TEXT DEFAULT 'Pending Hardcopy'"]
            ]);
            await this.ensureSqliteColumns('deliveries', [
                ['project_id', 'INTEGER DEFAULT 1'],
                ['driver_id', 'INTEGER'],
                ['delivered_at', 'TEXT'],
                ['paper_turnover_date', 'TEXT'],
                ['paper_turnover_status', "TEXT DEFAULT 'Pending Hardcopy'"],
                ['updated_at', 'TEXT'],
                ['rejection_remarks', 'TEXT'],
                ['recipient_contact', 'TEXT'],
                ['total_cartons', 'INTEGER DEFAULT 0'],
                ['status_details', 'TEXT'],
                ['signature_data', 'TEXT']
            ]);
            await this.ensureSqliteColumns('pod_photos', [
                ['project_id', 'INTEGER DEFAULT 1']
            ]);
            await this.ensureSqliteColumns('routes', [
                ['project_id', 'INTEGER DEFAULT 1']
            ]);
            await this.ensureSqliteColumns('item_checklists', [
                ['project_id', 'INTEGER DEFAULT 1']
            ]);
            await this.ensureSqliteColumns('iar_documents', [
                ['project_id', 'INTEGER DEFAULT 1']
            ]);
            await this.ensureSqliteColumns('messages', [
                ['project_id', 'INTEGER DEFAULT 1'],
                ['sender_role', 'TEXT'],
                ['region', 'TEXT']
            ]);
            await this.ensureSqliteColumns('field_delays', [
                ['status', "TEXT DEFAULT 'Active'"],
                ['resolution_status', "TEXT DEFAULT 'Open'"],
                ['backup_driver_id', 'INTEGER'],
                ['resolution_note', "TEXT DEFAULT ''"],
                ['resolved_at', 'TEXT'],
                ['resolved_by', 'INTEGER'],
                ['resolution_notes', "TEXT DEFAULT ''"]
            ]);
            await this.ensureSqliteColumns('pod_photos', [
                ['project_id', 'INTEGER NOT NULL DEFAULT 1'],
                ['original_sha256', 'TEXT'],
                ['watermarked_sha256', 'TEXT'],
                ['geofence_distance_m', 'REAL'],
                ['geofence_flagged', 'INTEGER DEFAULT 0'],
                ['time_drift_seconds', 'REAL'],
                ['time_drift_flagged', 'INTEGER DEFAULT 0']
            ]);
            await this.ensureSqliteColumns('schools', [
                ['project_id', 'INTEGER DEFAULT 1'],
                ['contact_position', 'TEXT'],
                ['contact_email', 'TEXT'],
                ['lot2_code', 'TEXT'],
                ['lot2_carton', 'INTEGER DEFAULT 0'],
                ['lot2_cbm', 'REAL DEFAULT 0'],
                ['lot2_vol_wt', 'REAL DEFAULT 0'],
                ['lot2_gross_wt', 'REAL DEFAULT 0'],
                ['lot9_code', 'TEXT'],
                ['lot9_carton', 'INTEGER DEFAULT 0'],
                ['lot9_cbm', 'REAL DEFAULT 0'],
                ['lot9_vol_wt', 'REAL DEFAULT 0'],
                ['lot9_gross_wt', 'REAL DEFAULT 0'],
                ['lot11_code', 'TEXT'],
                ['lot11_carton', 'INTEGER DEFAULT 0'],
                ['lot11_cbm', 'REAL DEFAULT 0'],
                ['lot11_vol_wt', 'REAL DEFAULT 0'],
                ['lot11_gross_wt', 'REAL DEFAULT 0'],
                ['lot_allocations', "TEXT DEFAULT '{}'"],
                ['assigned_lots_label', "TEXT DEFAULT ''"],
                ['total_cartons', 'INTEGER DEFAULT 0'],
                ['warehouse', 'TEXT'],
                ['delivery_status', "TEXT DEFAULT 'Pending'"],
                ['received_by', 'TEXT'],
                ['date_received', 'TEXT'],
                ['received_position', 'TEXT'],
                ['received_contact', 'TEXT'],
                ['lot2_auth', 'TEXT'],
                ['lot7_auth', 'TEXT'],
                ['lot9_auth', 'TEXT'],
                ['lot11_auth', 'TEXT'],
                ['remarks', 'TEXT'],
                ['authorization', "TEXT DEFAULT ''"],
                ['in_target_region', 'INTEGER DEFAULT 1'],
                ['pin_verified', 'INTEGER DEFAULT 0']
            ]);

            // Migrate legacy SQLite schools table from global UNIQUE(school_id) to composite UNIQUE(project_id, school_id)
            await this.migrateSqliteSchoolsUniqueConstraint();
        } else if (this.dialect === 'postgres') {
            const pgAlterStmts = [
                "ALTER TABLE projects ADD COLUMN IF NOT EXISTS cargo_type TEXT DEFAULT 'Educational Equipment'",
                "ALTER TABLE projects ADD COLUMN IF NOT EXISTS lot_schema TEXT DEFAULT '[]'",
                "ALTER TABLE projects ADD COLUMN IF NOT EXISTS regions_json TEXT DEFAULT '[]'",
                'ALTER TABLE projects ADD COLUMN IF NOT EXISTS quotation_date DATE',
                'ALTER TABLE projects ADD COLUMN IF NOT EXISTS transaction_date DATE',
                'ALTER TABLE projects ADD COLUMN IF NOT EXISTS target_completion_date DATE',
                'ALTER TABLE users ADD COLUMN IF NOT EXISTS project_id INTEGER DEFAULT 1',
                "ALTER TABLE users ADD COLUMN IF NOT EXISTS allowed_projects TEXT DEFAULT 'ALL'",
                'ALTER TABLE users ADD COLUMN IF NOT EXISTS role_title TEXT',
                'ALTER TABLE users ADD COLUMN IF NOT EXISTS permissions JSONB',
                'ALTER TABLE users ADD COLUMN IF NOT EXISTS last_seen_at TEXT',
                'ALTER TABLE sessions ADD COLUMN IF NOT EXISTS active_project_id INTEGER DEFAULT 1',
                'ALTER TABLE schools ADD COLUMN IF NOT EXISTS project_id INTEGER NOT NULL DEFAULT 1',
                "ALTER TABLE schools ADD COLUMN IF NOT EXISTS lot_allocations TEXT DEFAULT '{}'",
                "ALTER TABLE schools ADD COLUMN IF NOT EXISTS assigned_lots_label TEXT DEFAULT ''",
                'ALTER TABLE shipments ADD COLUMN IF NOT EXISTS project_id INTEGER NOT NULL DEFAULT 1',
                'ALTER TABLE shipments ADD COLUMN IF NOT EXISTS quotation_date DATE',
                'ALTER TABLE shipments ADD COLUMN IF NOT EXISTS transaction_date DATE',
                'ALTER TABLE shipments ADD COLUMN IF NOT EXISTS target_completion_date DATE',
                'ALTER TABLE shipments ADD COLUMN IF NOT EXISTS delivered_at TIMESTAMPTZ',
                'ALTER TABLE shipments ADD COLUMN IF NOT EXISTS paper_turnover_date TIMESTAMPTZ',
                "ALTER TABLE shipments ADD COLUMN IF NOT EXISTS paper_turnover_status TEXT DEFAULT 'Pending Hardcopy'",
                'ALTER TABLE deliveries ADD COLUMN IF NOT EXISTS project_id INTEGER NOT NULL DEFAULT 1',
                'ALTER TABLE deliveries ADD COLUMN IF NOT EXISTS delivered_at TEXT',
                'ALTER TABLE deliveries ADD COLUMN IF NOT EXISTS paper_turnover_date TIMESTAMPTZ',
                "ALTER TABLE deliveries ADD COLUMN IF NOT EXISTS paper_turnover_status TEXT DEFAULT 'Pending Hardcopy'",
                'ALTER TABLE deliveries ADD COLUMN IF NOT EXISTS updated_at TIMESTAMPTZ',
                'ALTER TABLE deliveries ADD COLUMN IF NOT EXISTS signature_data TEXT',
                'ALTER TABLE pod_photos ADD COLUMN IF NOT EXISTS project_id INTEGER NOT NULL DEFAULT 1',
                'ALTER TABLE pod_photos ADD COLUMN IF NOT EXISTS original_sha256 TEXT',
                'ALTER TABLE pod_photos ADD COLUMN IF NOT EXISTS watermarked_sha256 TEXT',
                'ALTER TABLE pod_photos ADD COLUMN IF NOT EXISTS geofence_distance_m DOUBLE PRECISION',
                'ALTER TABLE pod_photos ADD COLUMN IF NOT EXISTS geofence_flagged INTEGER DEFAULT 0',
                'ALTER TABLE pod_photos ADD COLUMN IF NOT EXISTS time_drift_seconds DOUBLE PRECISION',
                'ALTER TABLE pod_photos ADD COLUMN IF NOT EXISTS time_drift_flagged INTEGER DEFAULT 0',
                'ALTER TABLE routes ADD COLUMN IF NOT EXISTS project_id INTEGER NOT NULL DEFAULT 1',
                'ALTER TABLE item_checklists ADD COLUMN IF NOT EXISTS project_id INTEGER NOT NULL DEFAULT 1',
                'ALTER TABLE iar_documents ADD COLUMN IF NOT EXISTS project_id INTEGER NOT NULL DEFAULT 1',
                'ALTER TABLE messages ADD COLUMN IF NOT EXISTS project_id INTEGER DEFAULT 1',
                "ALTER TABLE chat_channels ADD COLUMN IF NOT EXISTS dm_key TEXT DEFAULT ''",
                "ALTER TABLE field_delays ADD COLUMN IF NOT EXISTS status TEXT DEFAULT 'Active'",
                "ALTER TABLE field_delays ADD COLUMN IF NOT EXISTS resolution_status TEXT DEFAULT 'Open'",
                'ALTER TABLE field_delays ADD COLUMN IF NOT EXISTS backup_driver_id INTEGER',
                "ALTER TABLE field_delays ADD COLUMN IF NOT EXISTS resolution_note TEXT DEFAULT ''",
                'ALTER TABLE field_delays ADD COLUMN IF NOT EXISTS resolved_at TEXT',
                'ALTER TABLE field_delays ADD COLUMN IF NOT EXISTS resolved_by INTEGER',
                "ALTER TABLE field_delays ADD COLUMN IF NOT EXISTS resolution_notes TEXT DEFAULT ''",
                'ALTER TABLE schools DROP CONSTRAINT IF EXISTS schools_school_id_key',
                'CREATE UNIQUE INDEX IF NOT EXISTS uq_schools_project_school ON schools(project_id, school_id)',
                'ALTER TABLE pod_photos ALTER COLUMN watermarked_path TYPE TEXT'
            ];
            for (const s of pgAlterStmts) {
                try { await this.run(s); } catch (_) {}
            }
        } else if (this.dialect === 'mysql') {
            const mysqlCols = [
                ['projects', 'lot_schema', 'TEXT'],
                ['projects', 'regions_json', 'TEXT'],
                ['projects', 'quotation_date', 'DATE'],
                ['projects', 'transaction_date', 'DATE'],
                ['projects', 'target_completion_date', 'DATE'],
                ['users', 'project_id', 'INT DEFAULT 1'],
                ['users', 'allowed_projects', "VARCHAR(255) DEFAULT 'ALL'"],
                ['users', 'role_title', 'VARCHAR(255)'],
                ['users', 'permissions', 'JSON'],
                ['users', 'last_seen_at', 'VARCHAR(64)'],
                ['sessions', 'active_project_id', 'INT DEFAULT 1'],
                ['schools', 'project_id', 'INT NOT NULL DEFAULT 1'],
                ['schools', 'lot_allocations', 'TEXT'],
                ['schools', 'assigned_lots_label', 'TEXT'],
                ['shipments', 'project_id', 'INT NOT NULL DEFAULT 1'],
                ['shipments', 'quotation_date', 'DATE'],
                ['shipments', 'transaction_date', 'DATE'],
                ['shipments', 'target_completion_date', 'DATE'],
                ['shipments', 'delivered_at', 'DATETIME'],
                ['shipments', 'paper_turnover_date', 'DATETIME'],
                ['shipments', 'paper_turnover_status', "VARCHAR(64) DEFAULT 'Pending Hardcopy'"],
                ['deliveries', 'project_id', 'INT NOT NULL DEFAULT 1'],
                ['deliveries', 'paper_turnover_date', 'DATETIME'],
                ['deliveries', 'paper_turnover_status', "VARCHAR(64) DEFAULT 'Pending Hardcopy'"],
                ['deliveries', 'updated_at', 'DATETIME'],
                ['deliveries', 'signature_data', 'LONGTEXT'],
                ['pod_photos', 'project_id', 'INT NOT NULL DEFAULT 1'],
                ['pod_photos', 'original_sha256', 'VARCHAR(128)'],
                ['pod_photos', 'watermarked_sha256', 'VARCHAR(128)'],
                ['pod_photos', 'geofence_distance_m', 'DOUBLE'],
                ['pod_photos', 'geofence_flagged', 'INT DEFAULT 0'],
                ['pod_photos', 'time_drift_seconds', 'DOUBLE'],
                ['pod_photos', 'time_drift_flagged', 'INT DEFAULT 0'],
                ['routes', 'project_id', 'INT NOT NULL DEFAULT 1'],
                ['item_checklists', 'project_id', 'INT NOT NULL DEFAULT 1'],
                ['iar_documents', 'project_id', 'INT NOT NULL DEFAULT 1'],
                ['messages', 'project_id', 'INT DEFAULT 1'],
                ['field_delays', 'status', "VARCHAR(32) DEFAULT 'Active'"],
                ['field_delays', 'resolution_status', "VARCHAR(32) DEFAULT 'Open'"],
                ['field_delays', 'backup_driver_id', 'INT'],
                ['field_delays', 'resolution_note', 'LONGTEXT'],
                ['field_delays', 'resolved_at', 'VARCHAR(64)'],
                ['field_delays', 'resolved_by', 'INT'],
                ['field_delays', 'resolution_notes', 'LONGTEXT']
            ];
            for (const [tbl, col, def] of mysqlCols) {
                try { await this.run(`ALTER TABLE ${tbl} ADD COLUMN ${col} ${def}`); } catch (_) {}
            }
            try { await this.run('ALTER TABLE pod_photos MODIFY COLUMN watermarked_path LONGTEXT'); } catch (_) {}
        }

        // Create performance indexes
        const indexes = [
            'CREATE INDEX IF NOT EXISTS idx_schools_project ON schools(project_id)',
            'CREATE INDEX IF NOT EXISTS idx_schools_project_region ON schools(project_id, region)',
            'CREATE INDEX IF NOT EXISTS idx_schools_region ON schools(region)',
            'CREATE INDEX IF NOT EXISTS idx_schools_division ON schools(division)',
            'CREATE INDEX IF NOT EXISTS idx_schools_status ON schools(delivery_status)',
            'CREATE INDEX IF NOT EXISTS idx_schools_target_region ON schools(in_target_region)',
            'CREATE INDEX IF NOT EXISTS idx_shipments_project ON shipments(project_id)',
            'CREATE INDEX IF NOT EXISTS idx_deliveries_project ON deliveries(project_id)',
            'CREATE INDEX IF NOT EXISTS idx_deliveries_school ON deliveries(school_id)',
            'CREATE INDEX IF NOT EXISTS idx_pod_project ON pod_photos(project_id)',
            'CREATE INDEX IF NOT EXISTS idx_pod_delivery ON pod_photos(delivery_id)',
            'CREATE INDEX IF NOT EXISTS idx_routes_project ON routes(project_id)',
            'CREATE INDEX IF NOT EXISTS idx_route_stops_route ON route_stops(route_id)',
            'CREATE INDEX IF NOT EXISTS idx_messages_driver ON messages(driver_id)',
            'CREATE INDEX IF NOT EXISTS idx_item_checklists_project ON item_checklists(project_id)',
            'CREATE INDEX IF NOT EXISTS idx_item_checklists_lot ON item_checklists(lot_no)',
            'CREATE INDEX IF NOT EXISTS idx_chat_channels_project ON chat_channels(project_id, type)',
            'CREATE INDEX IF NOT EXISTS idx_chat_channels_dm ON chat_channels(dm_key)',
            'CREATE INDEX IF NOT EXISTS idx_chat_messages_channel ON chat_messages(channel_id, id)',
            'CREATE INDEX IF NOT EXISTS idx_chat_messages_recipient ON chat_messages(recipient_id, is_read)'
        ];
        for (const idxSql of indexes) {
            try {
                await this.run(idxSql);
            } catch (_) {
                // Ignore if index already exists
            }
        }
    }

    async migrateSqliteSchoolsUniqueConstraint() {
        const meta = await this.get("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'schools'");
        const sql = String(meta?.sql || '');
        if (!/school_id\s+TEXT\s+UNIQUE/i.test(sql)) return;

        console.log('[DB] Migrating SQLite schools table to composite UNIQUE(project_id, school_id)...');
        const sqlite = this.sqlite;
        sqlite.exec('BEGIN TRANSACTION');
        try {
            sqlite.exec(`
                CREATE TABLE schools_new (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    project_id INTEGER NOT NULL DEFAULT 1,
                    school_id TEXT NOT NULL,
                    school_name TEXT NOT NULL,
                    region TEXT NOT NULL,
                    division TEXT NOT NULL,
                    municipality TEXT NOT NULL,
                    barangay TEXT DEFAULT 'Poblacion',
                    complete_address TEXT NOT NULL,
                    latitude DOUBLE PRECISION NOT NULL DEFAULT 10.3157,
                    longitude DOUBLE PRECISION NOT NULL DEFAULT 123.8854,
                    altitude_m DOUBLE PRECISION DEFAULT 0.0,
                    contract_no TEXT,
                    lot_no TEXT,
                    contact_person TEXT,
                    contact_position TEXT,
                    contact_number TEXT,
                    contact_email TEXT,
                    lot2_code TEXT,
                    lot2_carton INTEGER DEFAULT 0,
                    lot2_cbm DOUBLE PRECISION DEFAULT 0,
                    lot2_vol_wt DOUBLE PRECISION DEFAULT 0,
                    lot2_gross_wt DOUBLE PRECISION DEFAULT 0,
                    lot9_code TEXT,
                    lot9_carton INTEGER DEFAULT 0,
                    lot9_cbm DOUBLE PRECISION DEFAULT 0,
                    lot9_vol_wt DOUBLE PRECISION DEFAULT 0,
                    lot9_gross_wt DOUBLE PRECISION DEFAULT 0,
                    lot11_code TEXT,
                    lot11_carton INTEGER DEFAULT 0,
                    lot11_cbm DOUBLE PRECISION DEFAULT 0,
                    lot11_vol_wt DOUBLE PRECISION DEFAULT 0,
                    lot11_gross_wt DOUBLE PRECISION DEFAULT 0,
                    total_cartons INTEGER DEFAULT 0,
                    warehouse TEXT,
                    delivery_status TEXT DEFAULT 'Pending',
                    received_by TEXT,
                    date_received TEXT,
                    received_position TEXT,
                    received_contact TEXT,
                    lot2_auth TEXT,
                    lot7_auth TEXT,
                    lot9_auth TEXT,
                    lot11_auth TEXT,
                    remarks TEXT,
                    "authorization" TEXT DEFAULT '',
                    in_target_region INTEGER DEFAULT 1,
                    pin_verified INTEGER DEFAULT 0,
                    UNIQUE(project_id, school_id)
                )
            `);
            sqlite.exec(`
                INSERT INTO schools_new (
                    id, project_id, school_id, school_name, region, division, municipality, barangay, complete_address,
                    latitude, longitude, altitude_m, contract_no, lot_no,
                    contact_person, contact_position, contact_number, contact_email,
                    lot2_code, lot2_carton, lot2_cbm, lot2_vol_wt, lot2_gross_wt,
                    lot9_code, lot9_carton, lot9_cbm, lot9_vol_wt, lot9_gross_wt,
                    lot11_code, lot11_carton, lot11_cbm, lot11_vol_wt, lot11_gross_wt,
                    total_cartons, warehouse, delivery_status,
                    received_by, date_received, received_position, received_contact,
                    lot2_auth, lot7_auth, lot9_auth, lot11_auth, remarks, "authorization", in_target_region, pin_verified
                )
                SELECT
                    id, COALESCE(project_id, 1), school_id, school_name, region, division, municipality, COALESCE(barangay, 'Poblacion'), complete_address,
                    latitude, longitude, COALESCE(altitude_m, 0.0), contract_no, lot_no,
                    contact_person, contact_position, contact_number, contact_email,
                    lot2_code, COALESCE(lot2_carton, 0), COALESCE(lot2_cbm, 0), COALESCE(lot2_vol_wt, 0), COALESCE(lot2_gross_wt, 0),
                    lot9_code, COALESCE(lot9_carton, 0), COALESCE(lot9_cbm, 0), COALESCE(lot9_vol_wt, 0), COALESCE(lot9_gross_wt, 0),
                    lot11_code, COALESCE(lot11_carton, 0), COALESCE(lot11_cbm, 0), COALESCE(lot11_vol_wt, 0), COALESCE(lot11_gross_wt, 0),
                    COALESCE(total_cartons, 0), warehouse, COALESCE(delivery_status, 'Pending'),
                    received_by, date_received, received_position, received_contact,
                    lot2_auth, lot7_auth, lot9_auth, lot11_auth, remarks, COALESCE("authorization", ''), COALESCE(in_target_region, 1), COALESCE(pin_verified, 0)
                FROM schools
            `);
            sqlite.exec('DROP TABLE schools');
            sqlite.exec('ALTER TABLE schools_new RENAME TO schools');
            sqlite.exec('COMMIT');
            console.log('[DB] SQLite schools table migrated cleanly to UNIQUE(project_id, school_id).');
        } catch (err) {
            sqlite.exec('ROLLBACK');
            console.error('[DB] SQLite schools migration failed:', err.message);
            throw err;
        }
    }

    async seedDefaultProjects() {
        const now = new Date().toISOString();
        const seeds = [
            {
                code: 'SME2',
                name: 'SME 2 - Science & Math Equipment',
                client_name: 'Department of Education (DepEd - BLR)',
                contract_no: '2025-BLR4(001)-BVI-CB002-C171, C173 & C174',
                cargo_type: 'Science & Math Equipment (Lots 2, 9 & 11)',
                description: 'DepEd SME 2 Science, Mathematics Equipment & Anatomy Models delivery workspace (3,685 beneficiary schools across 6 delivery regions).',
                status: 'Active'
            },
            {
                code: 'MEXICO',
                name: 'MEXICO',
                client_name: 'DepEd / GKE Delivery Contract (MEXICO)',
                contract_no: 'GKE-MEXICO-2026-001',
                cargo_type: 'Contract Delivery Cargo',
                description: 'Dedicated MEXICO contract workspace ready for its own Excel (.xlsx) school masterlist upload, regional allocations, and POD audit.',
                status: 'Active'
            },
            {
                code: 'TEXTBOOKS',
                name: 'Textbooks',
                client_name: 'Department of Education (DepEd - Textbooks)',
                contract_no: 'DEPED-TXB-2026-001',
                cargo_type: 'Textbooks & Learning Modules',
                description: 'Dedicated DepEd Textbooks & Learning Modules workspace ready for textbook lot/school masterlist upload and regional delivery tracking.',
                status: 'Active'
            }
        ];

        for (const p of seeds) {
            const existing = await this.get('SELECT id FROM projects WHERE UPPER(code) = UPPER(?)', [p.code]);
            if (!existing) {
                await this.run(
                    `INSERT INTO projects (code, name, client_name, contract_no, cargo_type, description, status, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)`,
                    [p.code, p.name, p.client_name, p.contract_no, p.cargo_type, p.description, p.status, now]
                );
            }
        }

        const sme = await this.get("SELECT id FROM projects WHERE UPPER(code) = 'SME2'") || await this.get('SELECT id FROM projects ORDER BY id ASC LIMIT 1');
        const smeId = sme?.id || 1;

        // Backfill any unlinked rows to SME 2 workspace
        const backfillTables = ['schools', 'shipments', 'deliveries', 'routes', 'pod_photos', 'item_checklists', 'iar_documents', 'messages'];
        for (const tbl of backfillTables) {
            try {
                await this.run(`UPDATE ${tbl} SET project_id = ? WHERE project_id IS NULL OR project_id = 0`, [smeId]);
            } catch (_) {}
        }
        try {
            await this.run(`UPDATE users SET project_id = COALESCE(project_id, ?), allowed_projects = COALESCE(NULLIF(allowed_projects, ''), 'ALL')`, [smeId]);
        } catch (_) {}

        return smeId;
    }

    async syncProjectRegionsJson(projectId = 1) {
        const pid = Number(projectId || 1);
        const rows = await this.query(
            `SELECT DISTINCT region FROM schools WHERE project_id = ? AND region IS NOT NULL AND region != '' ORDER BY region ASC`,
            [pid]
        );
        const regions = rows.map(r => String(r.region || '').trim()).filter(Boolean);
        await this.run('UPDATE projects SET regions_json = ? WHERE id = ?', [JSON.stringify(regions), pid]);
        return regions;
    }

    async ensureProjectChatChannels(projectId = 1) {
        const pid = Number(projectId || 1);
        const now = new Date().toISOString();

        // 1. Ensure "# All Coordinators & HQ" channel exists for this project
        const hq = await this.get(
            "SELECT id FROM chat_channels WHERE project_id = ? AND type = 'all_coordinators' LIMIT 1",
            [pid]
        );
        if (!hq) {
            await this.run(
                `INSERT INTO chat_channels (project_id, type, region, name, dm_key, created_at)
                 VALUES (?, 'all_coordinators', 'ALL', '# All Coordinators & HQ', '', ?)`,
                [pid, now]
            );
        }

        // 2. Dynamically ensure one Regional Group Chat per distinct region in this project
        const regRows = await this.query(
            `SELECT DISTINCT region FROM schools WHERE project_id = ? AND region IS NOT NULL AND region != '' ORDER BY region ASC`,
            [pid]
        );
        const regions = regRows.map(r => String(r.region || '').trim()).filter(Boolean);
        const regionSet = new Set(regions);

        const existingGcs = await this.query(
            "SELECT id, region FROM chat_channels WHERE project_id = ? AND type = 'region_gc'",
            [pid]
        );
        const existingSet = new Set(existingGcs.map(c => String(c.region || '').trim()));

        for (const reg of regions) {
            if (!existingSet.has(reg)) {
                await this.run(
                    `INSERT INTO chat_channels (project_id, type, region, name, dm_key, created_at)
                     VALUES (?, 'region_gc', ?, ?, '', ?)`,
                    [pid, reg, `# ${reg} GC`, now]
                );
                existingSet.add(reg);
            }
        }

        // Clean up empty stale regional GCs that no longer match any region in this project
        for (const gc of existingGcs) {
            const gcReg = String(gc.region || '').trim();
            if (!regionSet.has(gcReg)) {
                const msgCnt = Number((await this.get('SELECT COUNT(*) as c FROM chat_messages WHERE channel_id = ?', [gc.id]))?.c || 0);
                if (msgCnt === 0) {
                    await this.run('DELETE FROM chat_channel_reads WHERE channel_id = ?', [gc.id]);
                    await this.run('DELETE FROM chat_channels WHERE id = ?', [gc.id]);
                }
            }
        }
    }

    async backfillLegacyLotAllocations(smeProjectId = 1) {
        const pid = Number(smeProjectId || 1);
        const canonicalSmeSchema = [
            { key: 'LOT 2', label: 'LOT 2', description: 'Science and Mathematics Equipment' },
            { key: 'LOT 9', label: 'LOT 9', description: 'Mathematical Tools and Instrument' },
            { key: 'LOT 11', label: 'LOT 11', description: 'Human Anatomy Models' }
        ];
        const smeProj = await this.get('SELECT id, code, cargo_type, lot_schema FROM projects WHERE id = ?', [pid]);
        if (smeProj && String(smeProj.code || '').toUpperCase() === 'SME2') {
            await this.run(
                `UPDATE projects SET cargo_type = ?, lot_schema = ? WHERE id = ?`,
                ['Science & Math Equipment (Lots 2, 9 & 11)', JSON.stringify(canonicalSmeSchema), pid]
            );
        }

        // Remove any phantom LOT 7 entries from SME 2 schools and normalize lot_allocations + total_cartons from real contract lots (Lots 2, 9, 11)
        const phantomCnt = Number((await this.get(
            `SELECT COUNT(*) as c FROM schools
             WHERE project_id = ?
               AND (
                   lot_allocations LIKE '%LOT 7%'
                   OR assigned_lots_label LIKE '%7%'
                   OR lot_no LIKE '%7%'
               )`,
            [pid]
        ))?.c || 0);

        if (phantomCnt > 0) {
            console.log(`[DB] Cleaning phantom LOT 7 allocations on ${phantomCnt} SME 2 schools...`);
            const dirtyRows = await this.query(
                `SELECT id, lot_allocations, lot2_carton, lot9_carton, lot11_carton, total_cartons, lot_no
                 FROM schools
                 WHERE project_id = ?
                   AND (lot_allocations LIKE '%LOT 7%' OR assigned_lots_label LIKE '%7%' OR lot_no LIKE '%7%')`,
                [pid]
            );

            const buildClean = (s) => {
                const alloc = parseJsonSafe(s.lot_allocations, {});
                delete alloc['LOT 7'];
                if (Number(s.lot2_carton || 0) > 0) alloc['LOT 2'] = Number(s.lot2_carton);
                else delete alloc['LOT 2'];
                if (Number(s.lot9_carton || 0) > 0) alloc['LOT 9'] = Number(s.lot9_carton);
                else delete alloc['LOT 9'];
                if (Number(s.lot11_carton || 0) > 0) alloc['LOT 11'] = Number(s.lot11_carton);
                else delete alloc['LOT 11'];
                const sumCtns = Object.values(alloc).reduce((acc, v) => acc + (Number.isFinite(Number(v)) ? Number(v) : 0), 0);
                const label = formatDynamicAssignedLots(alloc, '');
                return { allocJson: JSON.stringify(alloc), label, totalCartons: sumCtns };
            };

            if (this.dialect === 'sqlite') {
                const sqlite = this.sqlite;
                sqlite.exec('BEGIN TRANSACTION');
                try {
                    const stmt = sqlite.prepare('UPDATE schools SET lot_allocations = ?, assigned_lots_label = ?, lot_no = ?, total_cartons = ? WHERE id = ?');
                    for (const s of dirtyRows) {
                        const c = buildClean(s);
                        stmt.run(c.allocJson, c.label, c.label, c.totalCartons, s.id);
                    }
                    sqlite.exec('COMMIT');
                } catch (e) {
                    sqlite.exec('ROLLBACK');
                    throw e;
                }
            } else {
                for (const s of dirtyRows) {
                    const c = buildClean(s);
                    await this.run(
                        'UPDATE schools SET lot_allocations = ?, assigned_lots_label = ?, lot_no = ?, total_cartons = ? WHERE id = ?',
                        [c.allocJson, c.label, c.label, c.totalCartons, s.id]
                    );
                }
            }
        }

        // Fast backfill of SME 2 schools that do not yet have lot_allocations JSON populated
        const pendingCnt = Number((await this.get(
            `SELECT COUNT(*) as c FROM schools
             WHERE project_id = ? AND (lot_allocations IS NULL OR lot_allocations = '' OR lot_allocations = '{}')
               AND (COALESCE(lot2_carton,0) > 0 OR COALESCE(lot9_carton,0) > 0 OR COALESCE(lot11_carton,0) > 0 OR COALESCE(lot_no,'') != '')`,
            [pid]
        ))?.c || 0);
        if (pendingCnt === 0) return 0;

        console.log(`[DB] Backfilling dynamic lot_allocations & assigned_lots_label for ${pendingCnt} SME 2 schools...`);
        const rows = await this.query(
            `SELECT id, lot2_code, lot2_carton, lot9_code, lot9_carton, lot11_code, lot11_carton, lot_no
             FROM schools
             WHERE project_id = ? AND (lot_allocations IS NULL OR lot_allocations = '' OR lot_allocations = '{}')`,
            [pid]
        );

        if (this.dialect === 'sqlite') {
            const sqlite = this.sqlite;
            sqlite.exec('BEGIN TRANSACTION');
            try {
                const stmt = sqlite.prepare('UPDATE schools SET lot_allocations = ?, assigned_lots_label = ?, lot_no = ? WHERE id = ?');
                for (const s of rows) {
                    const alloc = {};
                    if (Number(s.lot2_carton || 0) > 0) alloc['LOT 2'] = Number(s.lot2_carton);
                    if (Number(s.lot9_carton || 0) > 0) alloc['LOT 9'] = Number(s.lot9_carton);
                    if (Number(s.lot11_carton || 0) > 0) alloc['LOT 11'] = Number(s.lot11_carton);
                    const label = formatDynamicAssignedLots(alloc, s.lot_no || '');
                    stmt.run(JSON.stringify(alloc), label, label, s.id);
                }
                sqlite.exec('COMMIT');
            } catch (e) {
                sqlite.exec('ROLLBACK');
                throw e;
            }
        } else if (this.dialect === 'postgres') {
            // Fast single-SQL Postgres backfill
            await this.run(
                `UPDATE schools SET
                    lot_allocations = json_strip_nulls(json_build_object(
                        'LOT 2', CASE WHEN COALESCE(lot2_carton, 0) > 0 THEN lot2_carton ELSE NULL END,
                        'LOT 9', CASE WHEN COALESCE(lot9_carton, 0) > 0 THEN lot9_carton ELSE NULL END,
                        'LOT 11', CASE WHEN COALESCE(lot11_carton, 0) > 0 THEN lot11_carton ELSE NULL END
                    ))::text,
                    assigned_lots_label = COALESCE(NULLIF(assigned_lots_label, ''), NULLIF(lot_no, ''), 'NO LOTS ASSIGNED')
                 WHERE project_id = ? AND (lot_allocations IS NULL OR lot_allocations = '' OR lot_allocations = '{}')`,
                [pid]
            );
        } else {
            for (const s of rows) {
                const alloc = {};
                if (Number(s.lot2_carton || 0) > 0) alloc['LOT 2'] = Number(s.lot2_carton);
                if (Number(s.lot9_carton || 0) > 0) alloc['LOT 9'] = Number(s.lot9_carton);
                if (Number(s.lot11_carton || 0) > 0) alloc['LOT 11'] = Number(s.lot11_carton);
                const label = formatDynamicAssignedLots(alloc, s.lot_no || '');
                await this.run('UPDATE schools SET lot_allocations = ?, assigned_lots_label = ?, lot_no = ? WHERE id = ?', [JSON.stringify(alloc), label, label, s.id]);
            }
        }
        return rows.length;
    }

    async ensureSqliteColumns(table, cols) {
        const existing = await this.query(`PRAGMA table_info(${table})`);
        const names = new Set(existing.map(c => c.name));
        for (const [colName, colDef] of cols) {
            if (!names.has(colName)) {
                await this.run(`ALTER TABLE ${table} ADD COLUMN ${colName} ${colDef}`);
            }
        }
    }

    async seedDefaultUsers() {
        const now = new Date().toISOString();
        const defaults = [
            {
                name: 'Asshlene Nicole Albaño',
                email: 'admin@gke.ph',
                password: 'Admin@2026',
                role: 'Super Admin',
                assigned_region: 'All Regions',
                phone: '09950030850',
                license_no: 'GKE-ADM-001',
                truck_plate: null,
                status: 'Active'
            },
            {
                name: 'Steph (Region XII Coordinator)',
                email: 'coord.r12@gke.ph',
                password: 'Coord@2026',
                role: 'Region Coordinator',
                assigned_region: 'Region XII',
                phone: '09173391108',
                license_no: 'GKE-CRD-R12',
                truck_plate: null,
                status: 'Active'
            },
            {
                name: 'Rolando Buya (Region VI Coord)',
                email: 'coord.r6@gke.ph',
                password: 'Coord@2026',
                role: 'Region Coordinator',
                assigned_region: 'Region VI',
                phone: '09178823344',
                license_no: 'GKE-CRD-R06',
                truck_plate: null,
                status: 'Active'
            },
            {
                name: 'Ed Embalsado',
                email: 'warehouse@gke.ph',
                password: 'Warehouse@2026',
                role: 'Warehouse Supervisor',
                assigned_region: 'All Regions',
                phone: '09182345678',
                license_no: 'GKE-WH-001',
                truck_plate: null,
                status: 'Active'
            },
            {
                name: 'Ramon Dela Cruz',
                email: 'driver1@gke.ph',
                password: 'Driver@2026',
                role: 'Field Driver',
                assigned_region: 'Region XII',
                phone: '09285551234',
                license_no: 'N01-14-089234',
                license_expiry: '2027-06-15',
                years_exp: 12,
                rating: 4.9,
                total_trips: 148,
                home_base: 'Bais City • General Santos Hub',
                truck_plate: 'LAU 3764 (TRK-001)',
                status: 'On-Trip'
            },
            {
                name: 'Jose Reyes',
                email: 'driver2@gke.ph',
                password: 'Driver@2026',
                role: 'Field Driver',
                assigned_region: 'Region VII',
                phone: '09187654321',
                license_no: 'N01-18-091432',
                license_expiry: '2026-12-31',
                years_exp: 8,
                rating: 4.7,
                total_trips: 112,
                home_base: 'Dumaguete City • Cebu Hub',
                truck_plate: 'JAG 4512 (TRK-002)',
                status: 'On-Trip'
            },
            {
                name: 'Mark Santos',
                email: 'driver3@gke.ph',
                password: 'Driver@2026',
                role: 'Field Driver',
                assigned_region: 'Region XI',
                phone: '09193456789',
                license_no: 'NCR-2019-003',
                license_expiry: '2027-03-20',
                years_exp: 10,
                rating: 4.5,
                total_trips: 95,
                home_base: 'Tanjay City • Davao Hub',
                truck_plate: 'DEF 9012 (TRK-003)',
                status: 'On-Trip'
            },
            {
                name: 'Pedro Garcia',
                email: 'driver4@gke.ph',
                password: 'Driver@2026',
                role: 'Field Driver',
                assigned_region: 'Region VI',
                phone: '09204567890',
                license_no: 'NCR-2022-004',
                license_expiry: '2028-01-10',
                years_exp: 6,
                rating: 4.8,
                total_trips: 78,
                home_base: 'Bayawan City • Iloilo Hub',
                truck_plate: 'GHI 3456 (TRK-004)',
                status: 'Active'
            }
        ];

        const existingUsersCnt = Number((await this.get('SELECT COUNT(*) as c FROM users'))?.c || 0);
        const adminCnt = Number((await this.get("SELECT COUNT(*) as c FROM users WHERE role = 'Super Admin'"))?.c || 0);

        // Only seed the initial user roster on a brand-new empty DB (so deleted users stay permanently deleted across restarts)
        // If users exist but zero Super Admins remain, seed only the primary Super Admin account as a lockout safeguard.
        const toSeed = existingUsersCnt === 0
            ? defaults
            : (adminCnt === 0 ? [defaults[0]] : []);

        for (const u of toSeed) {
            const existing = await this.get('SELECT id, password_hash, license_expiry FROM users WHERE email = ?', [u.email]);
            if (!existing) {
                await this.run(
                    `INSERT INTO users (name, email, password_hash, role, assigned_region, phone, license_no, license_expiry, years_exp, rating, total_trips, home_base, truck_plate, status, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                    [u.name, u.email, hashPassword(u.password), u.role, u.assigned_region, u.phone, u.license_no, u.license_expiry || null, u.years_exp || 5, u.rating || 4.8, u.total_trips || 0, u.home_base || '', u.truck_plate, u.status, now]
                );
            }
        }
    }

    async seedOperationalDemoData(smeProjectId = 1) {
        const pid = Number(smeProjectId || 1);
        // Ensure New Buenavista ES (130774), Surallah Central ES / Don Modesto Buenaflor Sr. ES have exact coordinates & demo records
        const nb = await this.get('SELECT * FROM schools WHERE project_id = ? AND school_id = ?', [pid, '130774']);
        const dm = await this.get('SELECT * FROM schools WHERE project_id = ? AND school_id = ?', [pid, '131034']);
        // Pick a 3rd Surallah/South Cotabato school from DB if 130765 isn't present
        let sc = await this.get('SELECT * FROM schools WHERE project_id = ? AND school_id = ?', [pid, '130765']);
        if (!sc) {
            sc = await this.get("SELECT * FROM schools WHERE project_id = ? AND region = 'Region XII' AND school_id NOT IN ('130774', '131034') AND UPPER(municipality) LIKE '%SURALLAH%' LIMIT 1", [pid]);
        }
        if (!sc) {
            sc = await this.get("SELECT * FROM schools WHERE project_id = ? AND region = 'Region XII' AND school_id NOT IN ('130774', '131034') LIMIT 1", [pid]);
        }

        // Update exact GPS & contract metadata on primary demo schools (preserve real lot allocations & carton counts)
        if (nb) {
            await this.run(
                `UPDATE schools SET
                    latitude = 6.375812, longitude = 124.743120, altitude_m = 309.0,
                    contract_no = '2025-BLR4(001)-BVI-CB002-C171, C173 & C174',
                    contact_person = COALESCE(NULLIF(contact_person, ''), 'Berlyn C. Malones'),
                    contact_position = COALESCE(NULLIF(contact_position, ''), 'Teacher V / School Head'),
                    contact_number = COALESCE(NULLIF(contact_number, ''), '0917-474-6258'),
                    delivery_status = 'Done',
                    received_by = COALESCE(NULLIF(received_by, ''), 'Berlyn C. Malones'),
                    date_received = COALESCE(NULLIF(date_received, ''), '2026-10-27'),
                    received_position = COALESCE(NULLIF(received_position, ''), 'Teacher V / School Head'),
                    received_contact = COALESCE(NULLIF(received_contact, ''), '0917-474-6258'),
                    remarks = COALESCE(NULLIF(remarks, ''), 'Delivered & IAR wet-ink signed'),
                    pin_verified = 1
                 WHERE id = ?`,
                [nb.id]
            );
        }
        if (dm) {
            await this.run(
                `UPDATE schools SET
                    latitude = 6.558300, longitude = 124.053100, altitude_m = 85.4,
                    contract_no = '2025-BLR4(001)-BVI-CB002-C171, C173 & C174',
                    pin_verified = 1
                 WHERE id = ?`,
                [dm.id]
            );
        }
        if (sc) {
            await this.run(
                `UPDATE schools SET
                    latitude = 6.372500, longitude = 124.748200, altitude_m = 312.5,
                    contract_no = '2025-BLR4(001)-BVI-CB002-C171, C173 & C174',
                    pin_verified = 1
                 WHERE id = ?`,
                [sc.id]
            );
        }

        const primaryDriver = await this.get("SELECT id, name, truck_plate FROM users WHERE role = 'Field Driver' ORDER BY id ASC LIMIT 1");
        const demoStops = [nb, sc, dm].filter(Boolean);
        const demoTotalCartons = demoStops.reduce((sum, s) => sum + Number(s.total_cartons || 0), 0);

        // Seed initial active shipment ONLY if shipments table is empty and a real driver + schools exist
        const shipCount = Number((await this.get('SELECT COUNT(*) as c FROM shipments'))?.c || 0);
        if (shipCount === 0 && primaryDriver && demoStops.length > 0) {
            const lotsText = formatAssignedLots(nb || demoStops[0]);
            await this.run(
                `INSERT INTO shipments (project_id, tracking_number, batch_number, contract_no, lot_no, supplier_consignor, driver_id, driver_name, vehicle_id, vehicle_plate, region, total_cartons, origin_hub, status, dispatch_date, estimated_completion, remarks)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                [
                    pid,
                    'GKE-2026-R12-001',
                    'DEPED-XII-BATCH-01',
                    '2025-BLR4(001)-BVI-CB002-C171, C173 & C174',
                    lotsText,
                    "METRO MOBILIA CORPORATION'S",
                    primaryDriver.id,
                    primaryDriver.name,
                    1,
                    primaryDriver.truck_plate || 'LAU 3764 (TRK-001)',
                    'Region XII',
                    demoTotalCartons,
                    'GKE General Santos Hub',
                    'In-Transit',
                    '2026-10-27',
                    '2026-10-28',
                    'Region XII Surallah & South Cotabato Route'
                ]
            );
        }

        // Seed deliveries if empty (using each school's actual carton allocation)
        const delCount = Number((await this.get('SELECT COUNT(*) as c FROM deliveries'))?.c || 0);
        if (delCount === 0 && nb) {
            const firstShip = await this.get('SELECT id FROM shipments WHERE project_id = ? ORDER BY id ASC LIMIT 1', [pid]);
            const shipId = firstShip?.id || 1;
            const d1 = await this.run(
                `INSERT INTO deliveries (project_id, shipment_id, driver_id, school_id, stop_order, cargo_description, delivery_status, arrived_at, delivered_at, recipient_name, recipient_designation, recipient_contact, total_cartons, status_details)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                [pid, shipId, primaryDriver?.id || null, nb.id, 1, `${formatAssignedLots(nb)} (${Number(nb.total_cartons || 0)} cartons)`, 'Delivered', '2026-10-27 08:48', '2026-10-27 09:26', 'Berlyn C. Malones', 'Teacher V / School Head', '0917-474-6258', Number(nb.total_cartons || 0), '4 watermarked delivery photos + 3 physical signatory IDs captured & approved']
            );
            const del1Id = d1.lastInsertRowid || 1;
            if (sc) {
                await this.run(
                    `INSERT INTO deliveries (project_id, shipment_id, driver_id, school_id, stop_order, cargo_description, delivery_status, arrived_at, delivered_at, recipient_name, recipient_designation, recipient_contact, total_cartons, status_details)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                    [pid, shipId, primaryDriver?.id || null, sc.id, 2, `${formatAssignedLots(sc)} (${Number(sc.total_cartons || 0)} cartons)`, 'In-Transit', null, null, sc.contact_person || 'School Property Custodian', sc.contact_position || 'Property Custodian', sc.contact_number || '', Number(sc.total_cartons || 0), 'Driver en route to Stop 2']
                );
            }
            if (dm) {
                await this.run(
                    `INSERT INTO deliveries (project_id, shipment_id, driver_id, school_id, stop_order, cargo_description, delivery_status, arrived_at, delivered_at, recipient_name, recipient_designation, recipient_contact, total_cartons, status_details)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                    [pid, shipId, primaryDriver?.id || null, dm.id, 3, `${formatAssignedLots(dm)} (${Number(dm.total_cartons || 0)} cartons)`, 'Pending', null, null, dm.contact_person || 'Meljore Myll M. Buac', dm.contact_position || 'Administrative Officer II', dm.contact_number || '', Number(dm.total_cartons || 0), 'Queued Stop 3 on Region XII route']
                );
            }

            // Seed POD photos for delivery #1 pointing to real generated assets
            const photos = [
                [del1Id, 'delivery', 'DEL-1', 'School Gate & Signage with Delivery Truck', '/assets/pod-mock/del-1-gate.svg', 6.375812, 124.743120, 310.2, 1.9, '2026-10-27 09:26 AM', 'Approved'],
                [del1Id, 'delivery', 'DEL-2', 'Unloading & Cargo Boxes with School ID Whiteboard', '/assets/pod-mock/del-2-unloading.svg', 6.375815, 124.743124, 307.7, 0.0, '2026-10-27 09:24 AM', 'Approved'],
                [del1Id, 'delivery', 'DEL-3', 'Equipment Staging & Count Inside Custodian Room', '/assets/pod-mock/del-3-staging.svg', 6.375818, 124.743128, 309.0, 2.6, '2026-10-27 09:23 AM', 'Approved'],
                [del1Id, 'delivery', 'DEL-4', 'School Head / Custodian Wet-Ink Signing of IAR', '/assets/pod-mock/del-4-signing.svg', 6.375814, 124.743122, 319.5, 0.0, '2026-10-27 09:14 AM', 'Approved'],
                [del1Id, 'signatory_id', 'ID-1', 'Inspector 1 Official ID (PRC Teacher ID - Florefes N. Panaguiton)', '/assets/pod-mock/id-1-prc.svg', 6.375814, 124.743122, 309.0, 0.0, '2026-10-27 09:23 AM', 'Approved'],
                [del1Id, 'signatory_id', 'ID-2', 'Inspector 2 Official ID (Philippines UMID - Elizabeth O. Antonino)', '/assets/pod-mock/id-2-umid.svg', 6.375814, 124.743122, 309.0, 0.0, '2026-10-27 09:24 AM', 'Approved'],
                [del1Id, 'signatory_id', 'ID-3', 'School Head / Custodian Official ID (DepEd ID - Berlyn C. Malones)', '/assets/pod-mock/id-3-deped.svg', 6.375814, 124.743122, 309.0, 0.0, '2026-10-27 09:25 AM', 'Approved']
            ];
            for (const p of photos) {
                await this.run(
                    `INSERT INTO pod_photos (delivery_id, section, slot_code, slot_label, watermarked_path, capture_lat, capture_lng, altitude_msnm, speed_kmh, captured_at, audit_status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                    p
                );
            }

            // Seed IAR doc
            const iarCount = Number((await this.get('SELECT COUNT(*) as c FROM iar_documents'))?.c || 0);
            if (iarCount === 0) {
                await this.run(
                    `INSERT INTO iar_documents (delivery_id, iar_number, physical_barcode, status, inspection_status, inspector_1_name, inspector_2_name, custodian_name, current_holder_name, current_location, school_signed_date, remarks)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                    [del1Id, 'IAR-2025-BLR4-C171-48283', 'BAR-DEPED-130774-BUENAVISTA', 'Signed at School', 'Complete', 'Florefes Noval Panaguiton (T-III / PRC #1048535)', 'Elizabeth Opello Antonino (T-II / UMID CRN-006-0089-9187-7)', 'Berlyn C. Malones (Teacher V / DepEd ID #4746258)', 'Ramon Dela Cruz (Driver TRK-001)', 'Driver Document Pouch (LAU 3764)', '2026-10-27 09:22', '3 copies carbonless wet-ink signed']
                );
            }
        }

        // Seed routes if empty
        const routeCount = Number((await this.get('SELECT COUNT(*) as c FROM routes'))?.c || 0);
        const driver1 = await this.get('SELECT id FROM users WHERE email = ?', ['driver1@gke.ph']);
        if (routeCount === 0 && nb) {
            const r1 = await this.run(
                `INSERT INTO routes (name, region, driver_id, truck_plate, status, total_distance_km, estimated_hours, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)`,
                ['Region XII - Surallah & South Cotabato Day 1', 'Region XII', driver1?.id || 5, 'LAU 3764 (TRK-001)', 'Active', 98.4, 2.35, '2026-10-27 06:30']
            );
            const routeId = r1.lastInsertRowid || 1;
            await this.run('INSERT INTO route_stops (route_id, school_id, stop_order, status) VALUES (?, ?, ?, ?)', [routeId, nb.id, 1, 'Delivered']);
            if (sc) await this.run('INSERT INTO route_stops (route_id, school_id, stop_order, status) VALUES (?, ?, ?, ?)', [routeId, sc.id, 2, 'En Route']);
            if (dm) await this.run('INSERT INTO route_stops (route_id, school_id, stop_order, status) VALUES (?, ?, ?, ?)', [routeId, dm.id, 3, 'Pending']);
        }

        // Seed chat messages if empty
        const msgCount = Number((await this.get('SELECT COUNT(*) as c FROM messages'))?.c || 0);
        if (msgCount === 0) {
            const seedMsgs = [
                ['coordinator', 'Steph (Region XII Coordinator)', 'Region Coordinator', driver1?.id || 5, nb?.id || 1, 'Region XII', 'Good morning Ramon! Route LAU 3764 is live. Please confirm arrival at Stop 1: New Buenavista ES (ID: 130774).', '2026-10-27 07:15'],
                ['driver', 'Ramon Dela Cruz', 'Field Driver', driver1?.id || 5, nb?.id || 1, 'Region XII', 'Copy Maam Steph! Arrived at New Buenavista ES with 27 cartons (Lot 2, 9 & 11). Coordinating with Maam Berlyn Malones now.', '2026-10-27 08:48'],
                ['coordinator', 'Steph (Region XII Coordinator)', 'Region Coordinator', driver1?.id || 5, nb?.id || 1, 'Region XII', 'Great! Please upload all 4 watermarked delivery photos + 3 physical Signatory ID photos (PRC, UMID, DepEd ID) before departing.', '2026-10-27 09:05'],
                ['driver', 'Ramon Dela Cruz', 'Field Driver', driver1?.id || 5, nb?.id || 1, 'Region XII', 'All 4 delivery photos and 3 ID photos uploaded and synced! Physical IAR wet-ink signed. Proceeding to Stop 2 now.', '2026-10-27 09:28']
            ];
            for (const m of seedMsgs) {
                await this.run(
                    `INSERT INTO messages (sender_type, sender_name, sender_role, driver_id, school_id, region, message, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)`,
                    m
                );
            }
        }

        // Seed Fleet Vehicles if empty
        const vehCount = Number((await this.get('SELECT COUNT(*) as c FROM vehicles'))?.c || 0);
        const drv1 = await this.get('SELECT id, name FROM users WHERE email = ?', ['driver1@gke.ph']);
        const drv2 = await this.get('SELECT id, name FROM users WHERE email = ?', ['driver2@gke.ph']);
        const drv3 = await this.get('SELECT id, name FROM users WHERE email = ?', ['driver3@gke.ph']);
        const drv4 = await this.get('SELECT id, name FROM users WHERE email = ?', ['driver4@gke.ph']);
        const nowIso = new Date().toISOString();

        if (vehCount === 0) {
            const seedVehicles = [
                ['TRK-001', 'LAU 3764', '2021 Isuzu ELF', 'Refrigerated Truck', 8000, 142500, 72, 'Active', drv1?.id || null, drv1?.name || 'Ramon Dela Cruz', 6.375812, 124.743120, 'Surallah, South Cotabato (Region XII)', 62, nowIso],
                ['TRK-002', 'JAG 4512', '2020 Hino 500', 'Wing Van', 12000, 98700, 55, 'Active', drv2?.id || null, drv2?.name || 'Jose Reyes', 10.315700, 123.885400, 'Metro Cebu • Mandaue Hub (Region VII)', 74, nowIso],
                ['TRK-003', 'DEF 9012', '2019 Mitsubishi Fuso FE', 'Flatbed Cargo Truck', 10000, 210300, 48, 'Needs Attention', drv3?.id || null, drv3?.name || 'Mark Santos', 6.749520, 125.357140, 'Digos City Checkpoint (Region XI)', 0, nowIso],
                ['TRK-004', 'GHI 3456', '2022 Toyota Dyna', 'Closed Van', 6000, 55400, 81, 'Loading / Idle', drv4?.id || null, drv4?.name || 'Pedro Garcia', 10.720200, 122.562100, 'Iloilo City Depot (Region VI)', 0, nowIso],
                ['TRK-005', 'KLM 7810', '2023 Isuzu Forward', 'Wing Van', 14000, 32100, 90, 'Active', null, 'Unassigned', 11.243300, 125.003000, 'Tacloban Logistics Hub (Region VIII)', 48, nowIso],
                ['TRK-006', 'NOP 5521', '2022 Hino 300', 'Closed Van', 7500, 64800, 66, 'Loading / Idle', null, 'Unassigned', 8.955000, 125.544000, 'Butuan Staging Depot (CARAGA)', 0, nowIso]
            ];
            for (const v of seedVehicles) {
                await this.run(
                    `INSERT INTO vehicles (truck_code, plate_number, truck_model, vehicle_type, capacity_kg, current_mileage, fuel_pct, status, assigned_driver_id, assigned_driver_name, current_lat, current_lng, current_location, speed_kmh, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                    v
                );
            }
        }

        // Reconcile vehicle-driver references & clean orphaned/stale dummy shipment data
        const allVeh = await this.query('SELECT id, truck_code, plate_number, assigned_driver_id, assigned_driver_name FROM vehicles');
        for (const v of allVeh) {
            let drv = v.assigned_driver_id
                ? await this.get("SELECT id, name FROM users WHERE id = ? AND role = 'Field Driver'", [v.assigned_driver_id])
                : null;
            if (!drv && v.assigned_driver_name && v.assigned_driver_name !== 'Unassigned') {
                drv = await this.get(
                    "SELECT id, name FROM users WHERE LOWER(name) = LOWER(?) AND role = 'Field Driver' LIMIT 1",
                    [v.assigned_driver_name]
                );
            }
            if (drv) {
                if (Number(v.assigned_driver_id) !== Number(drv.id) || v.assigned_driver_name !== drv.name) {
                    await this.run('UPDATE vehicles SET assigned_driver_id = ?, assigned_driver_name = ? WHERE id = ?', [drv.id, drv.name, v.id]);
                }
                await this.run('UPDATE users SET assigned_vehicle_id = ?, truck_plate = ? WHERE id = ?', [v.id, `${v.plate_number} (${v.truck_code})`, drv.id]);
            } else if (v.assigned_driver_id !== null || (v.assigned_driver_name && v.assigned_driver_name !== 'Unassigned')) {
                await this.run("UPDATE vehicles SET assigned_driver_id = NULL, assigned_driver_name = 'Unassigned' WHERE id = ?", [v.id]);
            }
        }

        // Remove conflicting dummy Region VII shipment (GKE-2026-R07-002) if it has zero deliveries and zero stops
        const dummyR7 = await this.get("SELECT id, driver_id FROM shipments WHERE tracking_number = 'GKE-2026-R07-002'");
        if (dummyR7) {
            const dCnt = Number((await this.get('SELECT COUNT(*) as c FROM deliveries WHERE shipment_id = ?', [dummyR7.id]))?.c || 0);
            if (dCnt === 0) {
                await this.run('DELETE FROM shipments WHERE id = ?', [dummyR7.id]);
            }
        }

        // Reconcile shipments.driver_id & deliveries.total_cartons against live users & actual school carton allocations
        const allShips = await this.query('SELECT id, driver_id, driver_name, project_id FROM shipments');
        for (const sh of allShips) {
            let drv = sh.driver_id ? await this.get('SELECT id, name FROM users WHERE id = ?', [sh.driver_id]) : null;
            if (!drv && sh.driver_name && sh.driver_name !== 'Unassigned') {
                drv = await this.get("SELECT id, name FROM users WHERE LOWER(name) = LOWER(?) AND role = 'Field Driver' LIMIT 1", [sh.driver_name]);
            }
            if (drv) {
                if (Number(sh.driver_id) !== Number(drv.id) || sh.driver_name !== drv.name) {
                    await this.run('UPDATE shipments SET driver_id = ?, driver_name = ? WHERE id = ?', [drv.id, drv.name, sh.id]);
                }
            } else if (sh.driver_id !== null) {
                await this.run("UPDATE shipments SET driver_id = NULL, driver_name = 'Unassigned' WHERE id = ?", [sh.id]);
            }
        }

        // Sync deliveries.total_cartons from actual schools.total_cartons (eliminates hardcoded 27-carton mismatch)
        const delRows = await this.query(
            `SELECT d.id, d.total_cartons as del_ctns, s.total_cartons as sch_ctns
             FROM deliveries d
             JOIN schools s ON s.id = d.school_id
             WHERE COALESCE(s.total_cartons, 0) > 0 AND COALESCE(d.total_cartons, 0) != COALESCE(s.total_cartons, 0)`
        );
        for (const dr of delRows) {
            await this.run('UPDATE deliveries SET total_cartons = ? WHERE id = ?', [Number(dr.sch_ctns), dr.id]);
        }

        // Sync shipments.total_cartons & lot_no from real linked deliveries/schools
        const shipRows = await this.query('SELECT id, project_id, driver_id FROM shipments');
        for (const sh of shipRows) {
            const sumRow = await this.get(
                `SELECT COUNT(*) as c, COALESCE(SUM(COALESCE(NULLIF(s.total_cartons, 0), d.total_cartons, 0)), 0) as ctns
                 FROM deliveries d
                 LEFT JOIN schools s ON s.id = d.school_id
                 WHERE d.shipment_id = ?`,
                [sh.id]
            );
            if (Number(sumRow?.c || 0) > 0) {
                await this.run('UPDATE shipments SET total_cartons = ? WHERE id = ?', [Number(sumRow.ctns || 0), sh.id]);
            }
        }

        // Seed Maintenance Logs if empty
        const maintCount = Number((await this.get('SELECT COUNT(*) as c FROM maintenance_logs'))?.c || 0);
        if (maintCount === 0) {
            const v1 = await this.get("SELECT id FROM vehicles WHERE truck_code = 'TRK-001'");
            const v2 = await this.get("SELECT id FROM vehicles WHERE truck_code = 'TRK-002'");
            const v3 = await this.get("SELECT id FROM vehicles WHERE truck_code = 'TRK-003'");
            const logs = [
                [v3?.id || 3, 'TRK-003', 'Engine Check & Fuel Injector Diagnostics', '2026-11-24', 210300, 18500, 'GKE Davao Heavy Diesel Bay', 'Scheduled', '2027-02-24', 'Overdue engine check alert flagged after Digos City climb; inspect turbo hose & injectors.', nowIso],
                [v1?.id || 1, 'TRK-001', 'Preventive Maintenance (PMS 140k km)', '2026-10-18', 141200, 12400, 'Isuzu Gensan Authorized Service', 'Completed', '2027-01-18', 'Full synthetic oil change, brake pads replaced, reefer coolant topped up.', nowIso],
                [v2?.id || 2, 'TRK-002', 'Wing Van Hydraulics & Tire Rotation', '2026-11-05', 97800, 8900, 'Cebu Mandaue Fleet Workshop', 'Completed', '2027-02-05', 'Hydraulic seal replaced on left wing door; 6-wheel alignment calibrated.', nowIso]
            ];
            for (const l of logs) {
                await this.run(
                    `INSERT INTO maintenance_logs (vehicle_id, truck_code, service_type, service_date, mileage_at_service, cost_php, mechanic_shop, status, next_due_date, notes, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                    l
                );
            }
        }
    }

    async getTableMeta() {
        const result = [];
        for (const tbl of ALLOWED_TABLES) {
            try {
                const cnt = await this.get(`SELECT COUNT(*) as c FROM ${tbl}`);
                result.push({ name: tbl, count: Number(cnt?.c || 0) });
            } catch (_) {
                result.push({ name: tbl, count: 0 });
            }
        }
        return result;
    }

    async getTableColumns(table) {
        if (!ALLOWED_TABLES.includes(table)) throw new Error('Invalid table');
        if (this.dialect === 'sqlite') {
            const info = await this.query(`PRAGMA table_info(${table})`);
            return info.map(c => ({ name: c.name, type: c.type, pk: c.pk === 1 }));
        }
        if (this.dialect === 'postgres') {
            const info = await this.query(
                `SELECT column_name as name, data_type as type FROM information_schema.columns WHERE table_schema = 'public' AND table_name = ? ORDER BY ordinal_position`,
                [table]
            );
            return info.map(c => ({ name: c.name, type: c.type, pk: c.name === 'id' }));
        }
        if (this.dialect === 'mysql') {
            const info = await this.query(`SHOW COLUMNS FROM ${table}`);
            return info.map(c => ({ name: c.Field, type: c.Type, pk: c.Key === 'PRI' }));
        }
        return [];
    }

    async close() {
        try {
            if (this.pgPool) {
                const pool = this.pgPool;
                this.pgPool = null;
                await pool.end();
            }
        } catch (err) {
            console.error('[DB] Error closing PostgreSQL pool:', err?.message || err);
        }
        try {
            if (this.mysqlPool) {
                const pool = this.mysqlPool;
                this.mysqlPool = null;
                await pool.end();
            }
        } catch (err) {
            console.error('[DB] Error closing MySQL pool:', err?.message || err);
        }
        try {
            if (this.sqlite) {
                const sq = this.sqlite;
                this.sqlite = null;
                sq.close();
            }
        } catch (err) {
            console.error('[DB] Error closing SQLite handle:', err?.message || err);
        }
        this.initialized = false;
    }
}

export const db = new CloudReadyDB();
export default db;
