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
    TARGET_REGIONS,
    ALLOWED_TABLES,
    formatAssignedLots,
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

const PORT = Number(process.env.PORT || 8000);
const HOST = process.env.HOST || '0.0.0.0';
const UPLOADS_POD_DIR = path.join(__dirname, 'public', 'uploads', 'pod');
if (!fs.existsSync(UPLOADS_POD_DIR)) fs.mkdirSync(UPLOADS_POD_DIR, { recursive: true });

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

function readRawBody(req, maxBytes = 35 * 1024 * 1024) {
    return new Promise((resolve, reject) => {
        const chunks = [];
        let total = 0;
        req.on('data', chunk => {
            total += chunk.length;
            if (total > maxBytes) {
                reject(new Error('Payload too large'));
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
    return JSON.parse(buf.toString('utf8'));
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
    return safe;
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
        `SELECT u.* FROM sessions s
         JOIN users u ON u.id = s.user_id
         WHERE s.token = ? AND s.expires_at > ?`,
        [token, new Date().toISOString()]
    );
    return sanitizeUser(row);
}

// =========================================================================
// View Rendering Engine
// =========================================================================
function renderView(viewPath, data = {}, authUser = null) {
    const fullPath = path.join(__dirname, 'resources', 'views', viewPath);
    if (!fs.existsSync(fullPath)) return `<h1>404 View Not Found: ${escHtml(viewPath)}</h1>`;

    let content = fs.readFileSync(fullPath, 'utf8');
    const safeUserJson = JSON.stringify(authUser || null).replace(/</g, '\\u003c');
    const mergedData = { ...data, authUserJson: safeUserJson };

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
    layout = layout.replace(/@yield\('title',\s*'([^']+)'\)/g, title);
    layout = layout.replace(/@yield\('page_title',\s*'([^']+)'\)/g, pageTitle);
    layout = layout.replace(/@yield\('content'\)/g, body);

    return layout;
}

// =========================================================================
// Dynamic 2-Page PDF Collage Builder (Exact REGION 12-COLLAGE.pdf Layout)
// =========================================================================
function resolvePodPhoto(photo, school, delivery = null) {
    const rawPath = String(photo?.watermarked_path || '').trim();
    const isMockOrMissing = !rawPath || rawPath.startsWith('/assets/pod-mock/');
    let useDynamic = isMockOrMissing;
    if (!useDynamic && rawPath.startsWith('/uploads/')) {
        const safeRel = path.normalize(rawPath).replace(/^(\.\.(\/|\\|$))+/, '');
        const absFile = path.join(__dirname, 'public', safeRel);
        if (!fs.existsSync(absFile)) useDynamic = true;
    }
    return {
        ...photo,
        watermarked_path: useDynamic
            ? buildDynamicPodPhotoDataUri(photo?.slot_code || 'DEL-1', school, delivery)
            : rawPath
    };
}

async function buildCollageViewData(idParam) {
    let delivery = null;
    let school = null;
    const rawParam = String(idParam || '').trim();

    if (rawParam) {
        // 1. If 6+ digits (DepEd School ID, e.g. 131442), prioritize school_id lookup first
        if (/^\d{6,}$/.test(rawParam)) {
            school = await db.get('SELECT * FROM schools WHERE school_id = ?', [rawParam]);
            if (school) {
                delivery = await db.get('SELECT * FROM deliveries WHERE school_id = ? ORDER BY id DESC LIMIT 1', [school.id]);
            }
        }
        // 2. Try lookup by delivery numeric ID (e.g. /reports/pdf-collage/1)
        if (!school && /^\d+$/.test(rawParam)) {
            delivery = await db.get('SELECT * FROM deliveries WHERE id = ?', [Number(rawParam)]);
            if (delivery) {
                school = await db.get('SELECT * FROM schools WHERE id = ?', [delivery.school_id]);
            }
        }
        // 3. Fallback lookup by school_id string
        if (!school) {
            school = await db.get('SELECT * FROM schools WHERE school_id = ?', [rawParam]);
            if (school) {
                delivery = await db.get('SELECT * FROM deliveries WHERE school_id = ? ORDER BY id DESC LIMIT 1', [school.id]);
            }
        }
    }

    // Fallback to Delivery #1 (New Buenavista Elementary School)
    if (!school) {
        delivery = await db.get('SELECT * FROM deliveries ORDER BY id ASC LIMIT 1');
        if (delivery) {
            school = await db.get('SELECT * FROM schools WHERE id = ?', [delivery.school_id]);
        }
    }
    if (!school) {
        school = await db.get("SELECT * FROM schools WHERE school_id = '130774'") || await db.get('SELECT * FROM schools LIMIT 1');
    }

    // Fetch uploaded photos for this delivery and merge with school-specific dynamic SVG data URIs
    const photos = delivery
        ? await db.query('SELECT * FROM pod_photos WHERE delivery_id = ? ORDER BY slot_code ASC', [delivery.id])
        : [];

    const dynamicSet = buildDynamicSchoolPodPhotos(school, delivery);
    const delBySlot = new Map(
        photos
            .filter(p => p.section === 'delivery')
            .map(p => [String(p.slot_code || '').toUpperCase(), resolvePodPhoto(p, school, delivery)])
    );
    const idBySlot = new Map(
        photos
            .filter(p => p.section === 'signatory_id')
            .map(p => [String(p.slot_code || '').toUpperCase(), resolvePodPhoto(p, school, delivery)])
    );

    const finalDelPhotos = dynamicSet.deliveryPhotos.map(slot => delBySlot.get(slot.slot_code) || slot);
    const finalIdPhotos = dynamicSet.idPhotos.map(slot => idBySlot.get(slot.slot_code) || slot);

    const deliveryPhotosHtml = finalDelPhotos.map(p => `
        <div class="delivery-photo-cell">
            <img src="${escHtml(p.watermarked_path)}" alt="${escHtml(p.slot_label)}" />
        </div>
    `).join('\n');

    const signatoryIdPhotosHtml = finalIdPhotos.map((p, idx) => {
        const isThirdCentered = finalIdPhotos.length === 3 && idx === 2;
        return `
        <div class="id-photo-cell ${isThirdCentered ? 'span-center' : ''}">
            <img src="${escHtml(p.watermarked_path)}" alt="${escHtml(p.slot_label)}" />
        </div>
        `;
    }).join('\n');

    const schoolName = (school?.school_name || 'NEW BUENAVISTA ELEMENTARY SCHOOL').toUpperCase();
    const schoolId = school?.school_id || '130774';
    const regionStr = (school?.region || 'REGION XII').toUpperCase();
    const muniStr = (school?.municipality || 'SURALLAH').toUpperCase();
    const divStr = (school?.division || 'SOUTH COTABATO').toUpperCase();
    const contractStr = (school?.contract_no || '2025-BLR4(001)-BVI-CB002-C171, C173 & C174').toUpperCase();
    const lotLine = formatAssignedLots(school || {});

    const receiverName = (delivery?.recipient_name || school?.received_by || school?.contact_person || 'BERLYN C. MALONES').toUpperCase();
    const receiverPosition = (delivery?.recipient_designation || school?.received_position || school?.contact_position || 'PROPERTY CUSTODIAN').toUpperCase();
    const receiverContact = delivery?.recipient_contact || school?.received_contact || school?.contact_number || '0917-474-6258';
    const dateReceived = school?.date_received || (delivery?.delivered_at ? String(delivery.delivered_at).slice(0, 10) : '2026-10-27');

    return {
        schoolName: escHtml(schoolName),
        schoolId: escHtml(schoolId),
        line1: escHtml(schoolName),
        line2: escHtml(`SCHOOL ID: ${schoolId}`),
        line3: escHtml(`REGION: ${regionStr} (${muniStr}, ${divStr})`),
        line4: escHtml(`CONTRACT NO.: ${contractStr}`),
        line5: escHtml(lotLine),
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
    // Static Assets (/assets/* and /uploads/*)
    // ---------------------------------------------------------------------
    if (pathname.startsWith('/assets/') || pathname.startsWith('/uploads/')) {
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
    // Public API: Ping & Auth
    // ---------------------------------------------------------------------
    if (pathname === '/api/v1/ping' && method === 'GET') {
        const cnt = await db.get('SELECT COUNT(*) as c FROM schools');
        return sendJson(res, {
            status: 'online',
            dialect: db.dialect,
            connection: db.connectionInfo,
            total_schools: Number(cnt?.c || 0),
            server_time: new Date().toISOString()
        });
    }

    if (pathname === '/api/v1/auth/login' && method === 'POST') {
        try {
            const { email, identifier, password, remember, app_mode } = await readJsonBody(req);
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

            const token = crypto.randomBytes(32).toString('hex');
            const ttlMs = (remember ? 7 : 1) * 24 * 60 * 60 * 1000;
            const expiresAt = new Date(Date.now() + ttlMs).toISOString();
            const now = new Date().toISOString();

            await db.run('INSERT INTO sessions (token, user_id, expires_at, created_at) VALUES (?, ?, ?, ?)', [token, user.id, expiresAt, now]);
            await db.run('UPDATE users SET last_login_at = ? WHERE id = ?', [now, user.id]);

            const maxAge = Math.floor(ttlMs / 1000);
            const cookie = `gke_session=${encodeURIComponent(token)}; HttpOnly; Path=/; SameSite=Lax; Max-Age=${maxAge}`;
            const safe = sanitizeUser(user);
            const dest = userIsDriver ? '/driver/pwa' : '/dashboard';
            return sendJson(res, { user: safe, redirect: dest }, 200, { 'Set-Cookie': cookie });
        } catch (err) {
            return sendJson(res, { error: err.message }, 400);
        }
    }

    if (pathname === '/api/v1/auth/logout' && method === 'POST') {
        const cookies = parseCookies(req);
        if (cookies.gke_session) {
            await db.run('DELETE FROM sessions WHERE token = ?', [cookies.gke_session]);
        }
        return sendJson(res, { ok: true }, 200, { 'Set-Cookie': 'gke_session=; HttpOnly; Path=/; SameSite=Lax; Max-Age=0' });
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
    // Printable 2-Page Collage (/reports/pdf-collage/:id)
    // Note: Exact /reports/pdf-collage opens the School-First Master List below
    // ---------------------------------------------------------------------
    if (pathname.startsWith('/reports/pdf-collage/') && pathname.split('/')[3]) {
        if (authUser && isDriverRole(authUser.role)) {
            return redirect(res, '/driver/pwa');
        }
        const idPart = decodeURIComponent(pathname.split('/')[3] || '');
        const viewData = await buildCollageViewData(idPart);
        return sendHtml(res, renderView('reports/pdf-collage.blade.php', viewData, authUser));
    }

    // ---------------------------------------------------------------------
    // Protected API Endpoints (Require Auth)
    // ---------------------------------------------------------------------
    if (pathname.startsWith('/api/v1/')) {
        if (!authUser) {
            return sendJson(res, { error: 'Authentication required' }, 401);
        }

        // Helper: enforce Region Coordinator scope
        const getEffectiveRegion = (requestedRegion) => {
            if (authUser.role === 'Region Coordinator' && authUser.assigned_region && authUser.assigned_region !== 'All Regions') {
                return authUser.assigned_region;
            }
            return requestedRegion || 'All Regions';
        };

        // 1. Multi-Region & Division Dashboard Analytics
        if (pathname === '/api/v1/dashboard/analytics' && method === 'GET') {
            const reqReg = getEffectiveRegion(url.searchParams.get('region'));
            const regionalCards = [];
            for (const reg of TARGET_REGIONS) {
                const agg = await db.get(
                    `SELECT COUNT(*) as total,
                        SUM(CASE WHEN delivery_status IN ('Done','Delivered','Completed') THEN 1 ELSE 0 END) as done,
                        SUM(CASE WHEN delivery_status NOT IN ('Done','Delivered','Completed') THEN 1 ELSE 0 END) as pending,
                        COUNT(DISTINCT division) as divisions,
                        SUM(total_cartons) as cartons
                     FROM schools WHERE region = ?`,
                    [reg]
                );
                const total = Number(agg?.total || 0);
                const done = Number(agg?.done || 0);
                const pending = Number(agg?.pending || 0);
                regionalCards.push({
                    region: reg,
                    total,
                    done,
                    pending,
                    divisions: Number(agg?.divisions || 0),
                    cartons: Number(agg?.cartons || 0),
                    pct: total > 0 ? Math.round((done / total) * 10000) / 100 : 0
                });
            }

            const filterBySingleRegion = reqReg && reqReg !== 'All Regions' && TARGET_REGIONS.includes(reqReg);
            const whereClause = filterBySingleRegion ? 'WHERE region = ?' : 'WHERE in_target_region = 1';
            const whereParams = filterBySingleRegion ? [reqReg] : [];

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

            const nw = await db.get('SELECT COUNT(*) as c FROM schools');
            const podCnt = await db.get('SELECT COUNT(*) as c FROM pod_photos');
            const chkCnt = await db.get('SELECT COUNT(*) as c FROM item_checklists');

            const actTotal = Number(lotRow?.total || 0);
            const actDone = Number(lotRow?.done || 0);
            return sendJson(res, {
                selectedRegion: reqReg,
                summary: {
                    nationwideTotal: Number(nw?.c || 0),
                    podPhotoCount: Number(podCnt?.c || 0),
                    checklistCount: Number(chkCnt?.c || 0)
                },
                activeTotals: {
                    total: actTotal,
                    done: actDone,
                    pending: Number(lotRow?.pending || 0),
                    cartons: Number(lotRow?.cartons || 0),
                    pct: actTotal > 0 ? Math.round((actDone / actTotal) * 10000) / 100 : 0
                },
                regionalCards,
                divisions,
                lots: {
                    lot2: { cartons: Number(lotRow?.l2_ctns || 0), cbm: Number(lotRow?.l2_cbm || 0), gross_wt: Number(lotRow?.l2_wt || 0) },
                    lot9: { cartons: Number(lotRow?.l9_ctns || 0), cbm: Number(lotRow?.l9_cbm || 0), gross_wt: Number(lotRow?.l9_wt || 0) },
                    lot11: { cartons: Number(lotRow?.l11_ctns || 0), cbm: Number(lotRow?.l11_cbm || 0), gross_wt: Number(lotRow?.l11_wt || 0) }
                }
            });
        }

        // 2. Item Checklists
        if (pathname === '/api/v1/item-checklists' && method === 'GET') {
            const items = await db.query('SELECT * FROM item_checklists ORDER BY lot_no, source_sheet, id');
            return sendJson(res, { items });
        }

        // 3. Schools Search / List (Paginated across 9,734 schools with Remarks, Authorization & Photo Counts)
        if (pathname === '/api/v1/schools' && method === 'GET') {
            const q = (url.searchParams.get('q') || '').trim();
            const rawReg = url.searchParams.get('region') || 'All Regions';
            const division = (url.searchParams.get('division') || '').trim();
            const status = (url.searchParams.get('status') || '').trim();
            const authFilter = (url.searchParams.get('auth_filter') || '').trim();
            const hasPhotos = url.searchParams.get('has_photos') === '1';
            const sortMode = (url.searchParams.get('sort') || '').trim();
            const page = Math.max(1, Number(url.searchParams.get('page') || 1));
            const limit = Math.min(200, Math.max(1, Number(url.searchParams.get('limit') || 30)));
            const offset = (page - 1) * limit;

            const conditions = [];
            const params = [];

            const effectiveReg = authUser.role === 'Region Coordinator' && authUser.assigned_region && authUser.assigned_region !== 'All Regions'
                ? authUser.assigned_region
                : rawReg;

            if (effectiveReg === 'All Regions') {
                conditions.push('in_target_region = 1');
            } else if (effectiveReg !== 'NATIONWIDE') {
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

            const where = conditions.length > 0 ? 'WHERE ' + conditions.join(' AND ') : '';
            const countRow = await db.get(`SELECT COUNT(*) as c FROM schools ${where}`, params);

            const orderSql = sortMode === 'photos_first'
                ? `ORDER BY (CASE WHEN EXISTS (SELECT 1 FROM deliveries d JOIN pod_photos p ON p.delivery_id = d.id WHERE d.school_id = schools.id) THEN 1 ELSE 0 END) DESC, in_target_region DESC, CASE WHEN delivery_status IN ('Done','Delivered','Completed') THEN 1 ELSE 0 END DESC, pin_verified DESC, id ASC`
                : `ORDER BY in_target_region DESC, pin_verified DESC, CASE WHEN COALESCE("authorization",'') != '' THEN 1 ELSE 0 END DESC, id ASC`;

            const rawSchools = await db.query(
                `SELECT * FROM schools ${where} ${orderSql} LIMIT ? OFFSET ?`,
                [...params, limit, offset]
            );

            // Attach POD photo counts & latest delivery id for the current page cleanly
            const photoMap = new Map();
            if (rawSchools.length > 0) {
                const ids = rawSchools.map(s => s.id);
                const placeholders = ids.map(() => '?').join(',');
                const pRows = await db.query(
                    `SELECT d.school_id, MAX(d.id) as latest_delivery_id,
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
            }

            const schools = rawSchools.map(s => {
                const pm = photoMap.get(Number(s.id));
                return {
                    ...s,
                    remarks: s.remarks || '',
                    authorization: s.authorization || '',
                    latest_delivery_id: pm ? Number(pm.latest_delivery_id || 0) : null,
                    delivery_photos_count: pm ? Number(pm.del_cnt || 0) : 0,
                    id_photos_count: pm ? Number(pm.id_cnt || 0) : 0,
                    approved_photos_count: pm ? Number(pm.app_cnt || 0) : 0,
                    rejected_photos_count: pm ? Number(pm.rej_cnt || 0) : 0,
                    pending_photos_count: pm ? Number(pm.pend_cnt || 0) : 0
                };
            });

            // Fetch distinct divisions for active region filter
            let divWhere = '';
            const divParams = [];
            if (effectiveReg === 'All Regions') {
                divWhere = 'WHERE in_target_region = 1';
            } else if (effectiveReg !== 'NATIONWIDE') {
                divWhere = 'WHERE region = ?';
                divParams.push(effectiveReg);
            }
            const divRows = await db.query(`SELECT DISTINCT division FROM schools ${divWhere} ORDER BY division ASC`, divParams);
            const divisions = divRows.map(d => d.division).filter(Boolean);

            return sendJson(res, { schools, total: Number(countRow?.c || 0), page, limit, divisions });
        }

        // 4. Pin-Drop Editor: Save Updated School Coordinates
        const coordMatch = pathname.match(/^\/api\/v1\/schools\/(\d+)\/coordinates$/);
        if (coordMatch && method === 'PATCH') {
            const schoolDbId = Number(coordMatch[1]);
            const body = await readJsonBody(req);
            const lat = Number(body.latitude);
            const lng = Number(body.longitude);
            if (!Number.isFinite(lat) || !Number.isFinite(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
                return sendJson(res, { error: 'Valid latitude and longitude are required.' }, 400);
            }
            await db.run('UPDATE schools SET latitude = ?, longitude = ?, pin_verified = 1 WHERE id = ?', [lat, lng, schoolDbId]);
            const updated = await db.get('SELECT * FROM schools WHERE id = ?', [schoolDbId]);
            return sendJson(res, { ok: true, school: updated });
        }

        // 5. Inline School Delivery Status, Remarks & Authorization Update
        const statusMatch = pathname.match(/^\/api\/v1\/schools\/(\d+)\/(status|details)$/);
        if (statusMatch && method === 'PATCH') {
            const schoolDbId = Number(statusMatch[1]);
            const body = await readJsonBody(req);
            const existing = await db.get('SELECT * FROM schools WHERE id = ?', [schoolDbId]);
            if (!existing) return sendJson(res, { error: 'School not found.' }, 404);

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
                 WHERE id = ?`,
                [nextStatus, nextRemarks, nextAuth, nextDate, nextRecBy, nextRecPos, nextRecContact, schoolDbId]
            );
            const updated = await db.get('SELECT * FROM schools WHERE id = ?', [schoolDbId]);
            return sendJson(res, { ok: true, school: updated });
        }

        // 6. Active Route & Stops (for Route Planner & Driver PWA — supports ?driver_id=)
        if (pathname === '/api/v1/routes/active' && method === 'GET') {
            const reqDriverId = url.searchParams.get('driver_id');
            let route = null;
            if (reqDriverId) {
                route = await db.get('SELECT * FROM routes WHERE driver_id = ? ORDER BY id DESC LIMIT 1', [Number(reqDriverId)]);
            }
            if (!route) {
                route = await db.get('SELECT * FROM routes ORDER BY id DESC LIMIT 1');
            }
            let stops = [];
            if (route) {
                stops = await db.query(
                    `SELECT s.*, s.id as school_db_id, rs.stop_order, rs.status as stop_status
                     FROM route_stops rs
                     JOIN schools s ON s.id = rs.school_id
                     WHERE rs.route_id = ?
                     ORDER BY rs.stop_order ASC`,
                    [route.id]
                );
            }
            const coord = await db.get(
                "SELECT name, email, phone, assigned_region FROM users WHERE role = 'Region Coordinator' AND assigned_region = ? LIMIT 1",
                [route?.region || 'Region XII']
            ) || await db.get("SELECT name, email, phone, assigned_region FROM users WHERE role = 'Region Coordinator' LIMIT 1");

            return sendJson(res, {
                route,
                stops,
                coordinator: coord || { name: 'Steph (Region XII Coordinator)', phone: '0917-339-1108', assigned_region: 'Region XII' }
            });
        }

        if (pathname === '/api/v1/routes' && method === 'GET') {
            const routes = await db.query('SELECT * FROM routes ORDER BY id DESC');
            return sendJson(res, { routes });
        }

        if (pathname === '/api/v1/routes/dispatch' && method === 'POST') {
            const body = await readJsonBody(req);
            const stopIds = Array.isArray(body.stop_school_ids) ? body.stop_school_ids : [];
            const stopStatuses = Array.isArray(body.stop_statuses) ? body.stop_statuses : [];
            if (stopIds.length === 0) return sendJson(res, { error: 'At least one stop is required.' }, 400);

            const targetDriverId = Number(body.driver_id) || authUser.id;
            const now = new Date().toISOString().slice(0, 16).replace('T', ' ');
            const r = await db.run(
                `INSERT INTO routes (name, region, driver_id, truck_plate, status, total_distance_km, estimated_hours, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)`,
                [body.name || 'Dispatched Multi-Stop Route', body.region || 'Region XII', targetDriverId, body.truck_plate || 'LAU 3764', 'Active', Number(body.total_distance_km || 0), 2.0, now]
            );
            const routeId = r.lastInsertRowid;
            for (let i = 0; i < stopIds.length; i++) {
                const st = stopStatuses[i] || (i === 0 ? 'In-Transit' : 'Pending');
                await db.run('INSERT INTO route_stops (route_id, school_id, stop_order, status) VALUES (?, ?, ?, ?)', [routeId, Number(stopIds[i]), i + 1, st]);
            }
            return sendJson(res, { ok: true, route_id: routeId });
        }

        // 6B. Fleet Vehicles CRUD (/api/v1/vehicles)
        if (pathname === '/api/v1/vehicles' && method === 'GET') {
            const vehicles = await db.query('SELECT * FROM vehicles ORDER BY id ASC');
            return sendJson(res, { vehicles });
        }

        if (pathname === '/api/v1/vehicles' && method === 'POST') {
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
        if (pathname === '/api/v1/maintenance' && method === 'GET') {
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
            return sendJson(res, { logs });
        }

        if (pathname === '/api/v1/maintenance' && method === 'POST') {
            const b = await readJsonBody(req);
            if (!b.vehicle_id || !b.service_type || !b.service_date) {
                return sendJson(res, { error: 'Vehicle, service type, and service date are required.' }, 400);
            }
            const veh = await db.get('SELECT * FROM vehicles WHERE id = ?', [Number(b.vehicle_id)]);
            if (!veh) return sendJson(res, { error: 'Vehicle not found.' }, 404);

            const r = await db.run(
                `INSERT INTO maintenance_logs (vehicle_id, truck_code, service_type, service_date, mileage_at_service, cost_php, mechanic_shop, status, next_due_date, notes, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                [
                    veh.id,
                    veh.truck_code,
                    String(b.service_type).trim(),
                    String(b.service_date).trim(),
                    Number(b.mileage_at_service || veh.current_mileage || 0),
                    Number(b.cost_php || 0),
                    b.mechanic_shop || 'GKE Fleet Workshop',
                    b.status || 'Scheduled',
                    b.next_due_date || null,
                    b.notes || '',
                    new Date().toISOString()
                ]
            );
            if (b.status === 'In Progress') {
                await db.run("UPDATE vehicles SET status = 'In Maintenance' WHERE id = ?", [veh.id]);
            } else if (b.status === 'Completed') {
                const svcMileage = Number(b.mileage_at_service || 0);
                await db.run("UPDATE vehicles SET status = 'Active', current_mileage = CASE WHEN current_mileage > ? THEN current_mileage ELSE ? END WHERE id = ?", [svcMileage, svcMileage, veh.id]);
            }
            const created = await db.get('SELECT * FROM maintenance_logs WHERE id = ?', [r.lastInsertRowid]);
            return sendJson(res, { ok: true, log: created }, 201);
        }

        const maintIdMatch = pathname.match(/^\/api\/v1\/maintenance\/(\d+)$/);
        if (maintIdMatch && method === 'PATCH') {
            const logId = Number(maintIdMatch[1]);
            const b = await readJsonBody(req);
            const log = await db.get('SELECT * FROM maintenance_logs WHERE id = ?', [logId]);
            if (!log) return sendJson(res, { error: 'Maintenance log not found.' }, 404);
            const nextStatus = b.status || 'Completed';
            await db.run('UPDATE maintenance_logs SET status = ? WHERE id = ?', [nextStatus, logId]);
            if (nextStatus === 'Completed') {
                await db.run("UPDATE vehicles SET status = 'Active' WHERE id = ?", [log.vehicle_id]);
            }
            return sendJson(res, { ok: true });
        }

        // 6D. Drivers CRUD & Driver-Specific School Manifest + Multi-School Assignment
        if (pathname === '/api/v1/drivers' && method === 'GET') {
            const rows = await db.query(
                `SELECT id, name, email, role, assigned_region, phone, license_no, license_expiry, years_exp, rating, total_trips, home_base, assigned_vehicle_id, truck_plate, status
                 FROM users WHERE role = 'Field Driver' ORDER BY id ASC`
            );
            const drivers = [];
            for (const d of rows) {
                const latestRoute = await db.get('SELECT id FROM routes WHERE driver_id = ? ORDER BY id DESC LIMIT 1', [d.id]);
                let stopCnt = 0;
                if (latestRoute) {
                    const cRow = await db.get('SELECT COUNT(*) as c FROM route_stops WHERE route_id = ?', [latestRoute.id]);
                    stopCnt = Number(cRow?.c || 0);
                }
                drivers.push({ ...d, assigned_schools_count: stopCnt });
            }
            return sendJson(res, { drivers });
        }

        if (pathname === '/api/v1/drivers' && method === 'POST') {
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
                    `INSERT INTO users (name, email, password_hash, role, assigned_region, phone, license_no, license_expiry, years_exp, rating, total_trips, home_base, assigned_vehicle_id, truck_plate, status, created_at)
                     VALUES (?, ?, ?, 'Field Driver', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active', ?)`,
                    [
                        String(b.name).trim(),
                        String(b.email).trim().toLowerCase(),
                        hashPassword(b.password),
                        b.assigned_region || 'Region XII',
                        b.phone || '',
                        b.license_no || '',
                        b.license_expiry || '',
                        Number(b.years_exp || 3),
                        4.8,
                        0,
                        b.home_base || `${b.assigned_region || 'Region XII'} Hub`,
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

        // Helper: get or create driver's active route
        const getOrCreateDriverRoute = async (driver) => {
            let route = await db.get('SELECT * FROM routes WHERE driver_id = ? ORDER BY id DESC LIMIT 1', [driver.id]);
            if (!route) {
                const now = new Date().toISOString().slice(0, 16).replace('T', ' ');
                const r = await db.run(
                    `INSERT INTO routes (name, region, driver_id, truck_plate, status, total_distance_km, estimated_hours, created_at)
                     VALUES (?, ?, ?, ?, 'Active', 0, 0, ?)`,
                    [`${driver.name} — ${driver.assigned_region || 'DepEd'} Route`, driver.assigned_region || 'Region XII', driver.id, driver.truck_plate || 'Unassigned', now]
                );
                route = await db.get('SELECT * FROM routes WHERE id = ?', [r.lastInsertRowid]);
            }
            return route;
        };

        const drvShipMatch = pathname.match(/^\/api\/v1\/drivers\/(\d+)\/shipments$/);
        if (drvShipMatch && method === 'GET') {
            const drvId = Number(drvShipMatch[1]);
            const drv = sanitizeUser(await db.get('SELECT * FROM users WHERE id = ?', [drvId]));
            if (!drv) return sendJson(res, { error: 'Driver not found.' }, 404);
            const route = await db.get('SELECT * FROM routes WHERE driver_id = ? ORDER BY id DESC LIMIT 1', [drvId]);
            let stops = [];
            if (route) {
                stops = await db.query(
                    `SELECT s.*, s.id as school_db_id, rs.id as route_stop_id, rs.stop_order, rs.status as stop_status
                     FROM route_stops rs
                     JOIN schools s ON s.id = rs.school_id
                     WHERE rs.route_id = ?
                     ORDER BY rs.stop_order ASC`,
                    [route.id]
                );
            }
            const shipments = await db.query('SELECT * FROM shipments WHERE driver_id = ? OR LOWER(driver_name) = LOWER(?) ORDER BY id DESC', [drvId, drv.name]);
            return sendJson(res, { driver: drv, route, stops, shipments });
        }

        const drvAssignMatch = pathname.match(/^\/api\/v1\/drivers\/(\d+)\/assign-schools$/);
        if (drvAssignMatch && method === 'POST') {
            const drvId = Number(drvAssignMatch[1]);
            const drv = await db.get('SELECT * FROM users WHERE id = ?', [drvId]);
            if (!drv) return sendJson(res, { error: 'Driver not found.' }, 404);
            const b = await readJsonBody(req);
            const schoolIds = Array.isArray(b.school_ids) ? b.school_ids.map(Number).filter(Boolean) : [];
            if (schoolIds.length === 0) return sendJson(res, { error: 'Select at least one school.' }, 400);

            const route = await getOrCreateDriverRoute(drv);
            const existingStops = await db.query('SELECT school_id, stop_order FROM route_stops WHERE route_id = ?', [route.id]);
            const existingSet = new Set(existingStops.map(x => Number(x.school_id)));
            let nextOrder = existingStops.reduce((m, x) => Math.max(m, Number(x.stop_order || 0)), 0) + 1;
            let added = 0;

            for (const sid of schoolIds) {
                if (existingSet.has(sid)) continue;
                const sc = await db.get('SELECT * FROM schools WHERE id = ?', [sid]);
                if (!sc) continue;
                const st = ['Done', 'Delivered', 'Completed'].includes(sc.delivery_status) ? 'Done' : (sc.delivery_status || 'Pending');
                await db.run('INSERT INTO route_stops (route_id, school_id, stop_order, status) VALUES (?, ?, ?, ?)', [route.id, sid, nextOrder++, st]);
                added++;
            }
            return sendJson(res, { ok: true, route_id: route.id, added });
        }

        const drvStopStatusMatch = pathname.match(/^\/api\/v1\/drivers\/(\d+)\/stops\/(\d+)\/status$/);
        if (drvStopStatusMatch && method === 'PATCH') {
            const drvId = Number(drvStopStatusMatch[1]);
            const schoolDbId = Number(drvStopStatusMatch[2]);
            const b = await readJsonBody(req);
            const newStatus = String(b.status || 'Pending');
            const route = await db.get('SELECT * FROM routes WHERE driver_id = ? ORDER BY id DESC LIMIT 1', [drvId]);
            if (route) {
                await db.run('UPDATE route_stops SET status = ? WHERE route_id = ? AND school_id = ?', [newStatus, route.id, schoolDbId]);
            }
            const today = new Date().toISOString().slice(0, 10);
            await db.run(
                `UPDATE schools SET delivery_status = ?, date_received = CASE WHEN ? = 'Done' THEN COALESCE(NULLIF(date_received,''), ?) ELSE date_received END WHERE id = ?`,
                [newStatus, newStatus, today, schoolDbId]
            );
            await db.run('UPDATE deliveries SET delivery_status = ? WHERE school_id = ?', [newStatus, schoolDbId]);
            return sendJson(res, { ok: true, status: newStatus });
        }

        const drvStopDelMatch = pathname.match(/^\/api\/v1\/drivers\/(\d+)\/stops\/(\d+)$/);
        if (drvStopDelMatch && method === 'DELETE') {
            const drvId = Number(drvStopDelMatch[1]);
            const schoolDbId = Number(drvStopDelMatch[2]);
            const route = await db.get('SELECT * FROM routes WHERE driver_id = ? ORDER BY id DESC LIMIT 1', [drvId]);
            if (route) {
                await db.run('DELETE FROM route_stops WHERE route_id = ? AND school_id = ?', [route.id, schoolDbId]);
            }
            return sendJson(res, { ok: true });
        }

        // 6E. Shipments CRUD (/api/v1/shipments)
        if (pathname === '/api/v1/shipments' && method === 'GET') {
            const driverIdParam = url.searchParams.get('driver_id');
            let rows;
            if (driverIdParam) {
                const drv = await db.get('SELECT id, name FROM users WHERE id = ?', [Number(driverIdParam)]);
                rows = await db.query(
                    'SELECT * FROM shipments WHERE driver_id = ? OR LOWER(driver_name) = LOWER(?) ORDER BY id DESC',
                    [Number(driverIdParam), drv?.name || '']
                );
            } else {
                rows = await db.query('SELECT * FROM shipments ORDER BY id DESC');
            }
            const shipments = [];
            for (const s of rows) {
                const cnt = await db.get('SELECT COUNT(*) as c, SUM(total_cartons) as ctns FROM deliveries WHERE shipment_id = ?', [s.id]);
                shipments.push({
                    ...s,
                    school_count: Number(cnt?.c || 0),
                    total_cartons: Number(cnt?.ctns || s.total_cartons || 0)
                });
            }
            return sendJson(res, { shipments });
        }

        if (pathname === '/api/v1/shipments' && method === 'POST') {
            const b = await readJsonBody(req);
            if (!b.tracking_number || !b.driver_id || !b.vehicle_id) {
                return sendJson(res, { error: 'Tracking number, Driver, and Vehicle are required.' }, 400);
            }
            const drv = await db.get('SELECT * FROM users WHERE id = ?', [Number(b.driver_id)]);
            const veh = await db.get('SELECT * FROM vehicles WHERE id = ?', [Number(b.vehicle_id)]);
            if (!drv || !veh) return sendJson(res, { error: 'Selected driver or vehicle not found.' }, 404);

            const schoolIds = Array.isArray(b.school_ids) ? b.school_ids.map(Number).filter(Boolean) : [];
            let totalCtns = 0;
            const schoolsList = [];
            for (const sid of schoolIds) {
                const sc = await db.get('SELECT * FROM schools WHERE id = ?', [sid]);
                if (sc) {
                    schoolsList.push(sc);
                    totalCtns += Number(sc.total_cartons || 27);
                }
            }

            try {
                const ins = await db.run(
                    `INSERT INTO shipments (tracking_number, batch_number, contract_no, lot_no, supplier_consignor, driver_id, driver_name, vehicle_id, vehicle_plate, region, origin_hub, status, dispatch_date, estimated_completion, total_cartons, remarks)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'In-Transit', ?, ?, ?, ?)`,
                    [
                        String(b.tracking_number).trim(),
                        String(b.batch_number || 'DEPED-BATCH-NEW').trim(),
                        b.contract_no || '2025-BLR4(001)-BVI-CB002-C171, C173 & C174',
                        b.lot_no || 'LOT NO. 2, 9 & 11',
                        "METRO MOBILIA CORPORATION'S",
                        drv.id,
                        drv.name,
                        veh.id,
                        `${veh.plate_number} (${veh.truck_code})`,
                        b.region || drv.assigned_region || 'Region XII',
                        b.origin_hub || 'GKE Cebu Central Logistics Hub',
                        b.dispatch_date || new Date().toISOString().slice(0, 10),
                        b.estimated_completion || new Date(Date.now() + 2 * 86400000).toISOString().slice(0, 10),
                        totalCtns,
                        b.remarks || `${schoolsList.length} DepEd schools assigned`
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
                            `INSERT INTO deliveries (shipment_id, driver_id, school_id, stop_order, cargo_description, delivery_status, recipient_name, recipient_designation, recipient_contact, total_cartons, status_details)
                             VALUES (?, ?, ?, ?, ?, 'In-Transit', ?, ?, ?, ?, 'Assigned via New Shipment')`,
                            [shipId, drv.id, sc.id, i + 1, `${sc.lot_no || 'Lot 2, 9 & 11'} (${sc.total_cartons || 27} ctns)`, sc.contact_person || 'Property Custodian', sc.contact_position || 'Property Custodian', sc.contact_number || '', Number(sc.total_cartons || 27)]
                        );
                        if (!existingSet.has(sc.id)) {
                            await db.run('INSERT INTO route_stops (route_id, school_id, stop_order, status) VALUES (?, ?, ?, ?)', [route.id, sc.id, nextOrder++, i === 0 ? 'In-Transit' : 'Pending']);
                        }
                    }
                }
                const created = await db.get('SELECT * FROM shipments WHERE id = ?', [shipId]);
                return sendJson(res, { ok: true, shipment: created }, 201);
            } catch (err) {
                return sendJson(res, { error: err.message }, 400);
            }
        }

        // 7. Live Synced Chat Messages (Driver PWA <-> Web Admin Portal)
        if (pathname === '/api/v1/messages' && method === 'GET') {
            const messages = await db.query('SELECT * FROM messages ORDER BY id ASC LIMIT 100');
            return sendJson(res, { messages });
        }

        if (pathname === '/api/v1/messages' && method === 'POST') {
            const body = await readJsonBody(req);
            const text = String(body.message || '').trim();
            if (!text) return sendJson(res, { error: 'Message text required' }, 400);
            const now = new Date().toISOString().slice(0, 16).replace('T', ' ');
            const senderType = body.sender_type === 'driver' ? 'driver' : 'coordinator';
            const r = await db.run(
                `INSERT INTO messages (sender_type, sender_name, sender_role, driver_id, school_id, region, message, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)`,
                [senderType, body.sender_name || authUser.name, body.sender_role || authUser.role, authUser.id, body.school_id || null, body.region || authUser.assigned_region || 'Region XII', text, now]
            );
            const inserted = await db.get('SELECT * FROM messages WHERE id = ?', [r.lastInsertRowid]);
            return sendJson(res, { ok: true, message: inserted }, 201);
        }

        // 8. Driver PWA Stop Completion & Receiver Info + Photo Upload Sync
        if (pathname === '/api/v1/driver/sync' && method === 'POST') {
            const body = await readJsonBody(req);
            const school = await db.get('SELECT * FROM schools WHERE school_id = ?', [String(body.school_id || '')])
                || (body.school_db_id ? await db.get('SELECT * FROM schools WHERE id = ?', [Number(body.school_db_id)]) : null);
            if (!school) return sendJson(res, { error: 'School not found' }, 404);

            const now = new Date().toISOString().slice(0, 16).replace('T', ' ');
            const dateReceived = String(body.date_received || school.date_received || now.slice(0, 10));
            const recName = String(body.recipient_name || school.received_by || school.contact_person || 'Property Custodian').trim();
            const recPos = String(body.recipient_designation || school.received_position || school.contact_position || 'Property Custodian').trim();
            const recPhone = String(body.recipient_contact || school.received_contact || school.contact_number || '').trim();

            await db.run(
                `UPDATE schools SET
                    delivery_status = 'Done',
                    received_by = ?,
                    received_position = ?,
                    received_contact = ?,
                    date_received = ?,
                    remarks = CASE WHEN COALESCE(remarks,'') = '' OR LOWER(remarks) LIKE '%not yet%' THEN 'Delivered' ELSE remarks END
                 WHERE id = ?`,
                [recName, recPos, recPhone, dateReceived, school.id]
            );
            await db.run("UPDATE route_stops SET status = 'Done' WHERE school_id = ?", [school.id]);

            // Create or update delivery record with receiver details
            let del = await db.get('SELECT * FROM deliveries WHERE school_id = ? ORDER BY id DESC LIMIT 1', [school.id]);
            let deliveryId;
            if (!del) {
                const ins = await db.run(
                    `INSERT INTO deliveries (shipment_id, driver_id, school_id, stop_order, cargo_description, delivery_status, arrived_at, delivered_at, recipient_name, recipient_designation, recipient_contact, total_cartons, status_details)
                     VALUES (1, ?, ?, 1, ?, 'Delivered', ?, ?, ?, ?, ?, ?, 'Synced from Driver PWA')`,
                    [authUser.id, school.id, `${school.lot_no || 'Lot 2, 9 & 11'} (${school.total_cartons || 27} cartons)`, now, now, recName, recPos, recPhone, Number(body.total_cartons || school.total_cartons || 27)]
                );
                deliveryId = ins.lastInsertRowid;
            } else {
                deliveryId = del.id;
                await db.run(
                    `UPDATE deliveries SET delivery_status = 'Delivered', delivered_at = ?, recipient_name = ?, recipient_designation = ?, recipient_contact = ? WHERE id = ?`,
                    [now, recName, recPos, recPhone, deliveryId]
                );
            }

            // Save captured photos to disk & DB
            const savePhotos = async (arr, section) => {
                if (!Array.isArray(arr)) return;
                for (const p of arr) {
                    if (!p?.dataUrl || !p.dataUrl.startsWith('data:image/')) continue;
                    const match = p.dataUrl.match(/^data:image\/([a-zA-Z0-9+]+);base64,(.+)$/);
                    if (!match) continue;
                    const ext = match[1] === 'jpeg' ? 'jpg' : match[1];
                    const filename = `${school.school_id}_${p.code}_${Date.now()}.${ext}`;
                    fs.writeFileSync(path.join(UPLOADS_POD_DIR, filename), Buffer.from(match[2], 'base64'));
                    const webPath = `/uploads/pod/${filename}`;

                    const existingPhoto = await db.get('SELECT id FROM pod_photos WHERE delivery_id = ? AND slot_code = ?', [deliveryId, p.code]);
                    if (existingPhoto) {
                        await db.run("UPDATE pod_photos SET watermarked_path = ?, captured_at = ?, audit_status = 'Pending', rejection_reason = NULL WHERE id = ?", [webPath, now, existingPhoto.id]);
                    } else {
                        await db.run(
                            `INSERT INTO pod_photos (delivery_id, section, slot_code, slot_label, watermarked_path, capture_lat, capture_lng, altitude_msnm, speed_kmh, captured_at, audit_status)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 'Pending')`,
                            [deliveryId, section, p.code, p.label || p.code, webPath, school.latitude, school.longitude, school.altitude_m || 0, now]
                        );
                    }
                }
            };

            await savePhotos(body.delivery_photos, 'delivery');
            await savePhotos(body.id_photos, 'signatory_id');

            return sendJson(res, { ok: true, delivery_id: deliveryId, receiver: { name: recName, position: recPos, contact: recPhone, date_received: dateReceived } });
        }

        // 9. POD Audit Desk Data (List + Single-School Inspection + Approve/Reject)
        if (pathname === '/api/v1/pod-audit' && method === 'GET') {
            const delRows = await db.query(
                `SELECT d.*, s.school_id as school_code, s.school_name, s.region, s.division, s.municipality, s.contract_no, s.lot_no,
                        s.latitude, s.longitude, s.altitude_m, s.lot2_carton, s.lot9_carton, s.lot11_carton, s.total_cartons as school_total_cartons,
                        s.received_by, s.received_position, s.received_contact, s.date_received, s.remarks, s."authorization"
                 FROM deliveries d
                 JOIN schools s ON s.id = d.school_id
                 WHERE EXISTS (SELECT 1 FROM pod_photos p WHERE p.delivery_id = d.id)
                 ORDER BY d.id DESC LIMIT 50`
            );
            const allPhotos = await db.query('SELECT * FROM pod_photos ORDER BY slot_code ASC');
            const deliveries = delRows.map(d => {
                const schoolCtx = { ...d, school_id: d.school_code, total_cartons: d.total_cartons || d.school_total_cartons };
                return {
                    ...d,
                    delivery_photos: allPhotos
                        .filter(p => p.delivery_id === d.id && p.section === 'delivery')
                        .map(p => resolvePodPhoto(p, schoolCtx, d)),
                    id_photos: allPhotos
                        .filter(p => p.delivery_id === d.id && p.section === 'signatory_id')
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
            return sendJson(res, { deliveries, stats });
        }

        const podSchoolMatch = pathname.match(/^\/api\/v1\/pod-audit\/school\/([^/]+)$/);
        if (podSchoolMatch && method === 'GET') {
            const key = decodeURIComponent(podSchoolMatch[1]);
            const school = await db.get('SELECT * FROM schools WHERE school_id = ?', [key])
                || (/^\d+$/.test(key) ? await db.get('SELECT * FROM schools WHERE id = ?', [Number(key)]) : null);
            if (!school) return sendJson(res, { error: 'School not found.' }, 404);

            let del = await db.get('SELECT * FROM deliveries WHERE school_id = ? ORDER BY id DESC LIMIT 1', [school.id]);
            let photos = del
                ? await db.query('SELECT * FROM pod_photos WHERE delivery_id = ? ORDER BY slot_code ASC', [del.id])
                : [];
            const resolvedPhotos = photos.map(p => resolvePodPhoto(p, school, del));

            return sendJson(res, {
                school,
                delivery: del || {
                    id: null,
                    school_id: school.id,
                    school_code: school.school_id,
                    school_name: school.school_name,
                    region: school.region,
                    division: school.division,
                    municipality: school.municipality,
                    contract_no: school.contract_no,
                    lot_no: school.lot_no,
                    delivery_status: school.delivery_status,
                    recipient_name: school.received_by || school.contact_person || '',
                    recipient_designation: school.received_position || school.contact_position || '',
                    recipient_contact: school.received_contact || school.contact_number || '',
                    date_received: school.date_received || '',
                    remarks: school.remarks || '',
                    authorization: school.authorization || ''
                },
                delivery_photos: resolvedPhotos.filter(p => p.section === 'delivery'),
                id_photos: resolvedPhotos.filter(p => p.section === 'signatory_id')
            });
        }

        const podAuditMatch = pathname.match(/^\/api\/v1\/pod-photos\/(\d+)\/audit$/);
        if (podAuditMatch && method === 'PATCH') {
            const photoId = Number(podAuditMatch[1]);
            const body = await readJsonBody(req);
            const newAuditStatus = body.audit_status || 'Approved';
            const reason = body.rejection_reason ? String(body.rejection_reason).trim() : null;

            const photo = await db.get('SELECT * FROM pod_photos WHERE id = ?', [photoId]);
            if (!photo) return sendJson(res, { error: 'POD photo not found.' }, 404);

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
                        await db.run(
                            `INSERT INTO messages (sender_type, sender_name, sender_role, driver_id, school_id, region, message, created_at)
                             VALUES ('coordinator', ?, ?, ?, ?, ?, ?, ?)`,
                            [authUser.name, authUser.role, del.driver_id || authUser.id, del.school_id, school?.region || 'Region XII', `POD Re-take Needed [${school?.school_name || 'School'} • ${photo.slot_code}]: ${reason}`, now]
                        );
                    }
                } else if (allApproved) {
                    await db.run("UPDATE deliveries SET delivery_status = 'Delivered', rejection_remarks = NULL WHERE id = ?", [del.id]);
                    await db.run("UPDATE route_stops SET status = 'Done' WHERE school_id = ?", [del.school_id]);
                    await db.run("UPDATE schools SET delivery_status = 'Done' WHERE id = ?", [del.school_id]);
                }
            }
            return sendJson(res, { ok: true, audit_status: newAuditStatus, rejection_reason: reason });
        }

        // 10. Excel (.xlsx) Import & Export
        if (pathname === '/api/v1/excel/import' && method === 'POST') {
            try {
                const rawBuf = await readRawBody(req, 35 * 1024 * 1024);
                if (!rawBuf.length) return sendJson(res, { error: 'Empty file uploaded.' }, 400);
                const result = await importWorkbookBuffer(rawBuf);
                return sendJson(res, { ok: true, ...result });
            } catch (err) {
                return sendJson(res, { error: 'Excel parsing failed: ' + err.message }, 400);
            }
        }

        if (pathname === '/api/v1/excel/export' && method === 'GET') {
            try {
                const reqReg = getEffectiveRegion(url.searchParams.get('region'));
                const regionArg = reqReg && reqReg !== 'All Regions' ? reqReg : null;
                const xlsxBuf = await exportUpdatedWorkbookBuffer(regionArg);
                const stamp = new Date().toISOString().slice(0, 10);
                const suffix = regionArg ? '_' + regionArg.replace(/\s+/g, '_') : '_All_Regions';
                const filename = `GKE_DepEd_Updated_Status${suffix}_${stamp}.xlsx`;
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
        // SUPER ADMIN ONLY: Users & In-Browser Database Explorer/Editor
        // -----------------------------------------------------------------
        if (pathname.startsWith('/api/v1/admin/')) {
            if (authUser.role !== 'Super Admin') {
                return sendJson(res, { error: 'Super Admin access required.' }, 403);
            }

            // Users CRUD
            if (pathname === '/api/v1/admin/users' && method === 'GET') {
                const rows = await db.query('SELECT id, name, email, role, assigned_region, phone, license_no, truck_plate, status, last_login_at, created_at FROM users ORDER BY id ASC');
                return sendJson(res, { users: rows });
            }

            if (pathname === '/api/v1/admin/users' && method === 'POST') {
                const b = await readJsonBody(req);
                if (!b.name || !b.email || !b.password) return sendJson(res, { error: 'Name, email, and password are required.' }, 400);
                try {
                    const r = await db.run(
                        `INSERT INTO users (name, email, password_hash, role, assigned_region, phone, license_no, truck_plate, status, created_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
                        [b.name, b.email.trim().toLowerCase(), hashPassword(b.password), b.role || 'Field Driver', b.assigned_region || 'All Regions', b.phone || '', b.license_no || '', b.truck_plate || '', b.status || 'Active', new Date().toISOString()]
                    );
                    return sendJson(res, { ok: true, id: r.lastInsertRowid }, 201);
                } catch (err) {
                    return sendJson(res, { error: err.message }, 400);
                }
            }

            const userResetMatch = pathname.match(/^\/api\/v1\/admin\/users\/(\d+)\/reset-password$/);
            if (userResetMatch && method === 'POST') {
                const uid = Number(userResetMatch[1]);
                const b = await readJsonBody(req);
                if (!b.password || String(b.password).length < 6) return sendJson(res, { error: 'Password must be at least 6 characters.' }, 400);
                await db.run('UPDATE users SET password_hash = ? WHERE id = ?', [hashPassword(b.password), uid]);
                return sendJson(res, { ok: true });
            }

            const userIdMatch = pathname.match(/^\/api\/v1\/admin\/users\/(\d+)$/);
            if (userIdMatch && method === 'PUT') {
                const uid = Number(userIdMatch[1]);
                const b = await readJsonBody(req);
                await db.run(
                    `UPDATE users SET name = ?, email = ?, role = ?, assigned_region = ?, phone = ?, truck_plate = ?, status = ? WHERE id = ?`,
                    [b.name, b.email, b.role, b.assigned_region || 'All Regions', b.phone || '', b.truck_plate || '', b.status || 'Active', uid]
                );
                return sendJson(res, { ok: true });
            }
            if (userIdMatch && method === 'DELETE') {
                const uid = Number(userIdMatch[1]);
                if (uid === authUser.id) return sendJson(res, { error: 'Cannot delete your own active admin account.' }, 400);
                await db.run('DELETE FROM sessions WHERE user_id = ?', [uid]);
                await db.run('DELETE FROM users WHERE id = ?', [uid]);
                return sendJson(res, { ok: true });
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
                    const sanitizedRows = tbl === 'users' ? rows.map(sanitizeUser) : rows;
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
    // Protected Web Pages (RBAC Enforcement)
    // ---------------------------------------------------------------------
    if (!authUser) {
        if (pathname === '/driver/pwa' || pathname.startsWith('/driver/')) {
            return redirect(res, '/driver/login');
        }
        const nextUrl = encodeURIComponent(pathname + (url.search || ''));
        return redirect(res, `/login?next=${nextUrl}`);
    }

    // Driver PWA Route
    if (pathname === '/driver/pwa') {
        return sendHtml(res, renderView('driver/pwa.blade.php', {}, authUser));
    }

    // Auto-redirect Field Drivers away from Admin Web Portal to /driver/pwa
    if (isDriverRole(authUser.role)) {
        return redirect(res, '/driver/pwa');
    }

    // School-First PDF Collage Master List (/reports/pdf-collage)
    if (pathname === '/reports/pdf-collage' || pathname === '/reports/pdf-collage/') {
        return sendHtml(res, renderView('reports/pdf-collage-list.blade.php', {}, authUser));
    }

    // Super Admin Users & DB Screen
    if (pathname === '/admin/users') {
        if (authUser.role !== 'Super Admin') {
            return redirect(res, '/dashboard');
        }
        return sendHtml(res, renderView('admin/users.blade.php', {}, authUser));
    }

    // Standard Admin Portal Views
    if (pathname === '/' || pathname === '/dashboard') {
        return sendHtml(res, renderView('dashboard/index.blade.php', {}, authUser));
    }
    if (pathname === '/routes' || pathname.startsWith('/routes/')) {
        return sendHtml(res, renderView('routes/index.blade.php', {}, authUser));
    }
    if (pathname === '/tracking' || pathname.startsWith('/tracking/')) {
        return sendHtml(res, renderView('tracking/index.blade.php', {}, authUser));
    }
    if (pathname === '/shipments' || pathname.startsWith('/shipments/')) {
        return sendHtml(res, renderView('shipments/index.blade.php', {}, authUser));
    }
    if (pathname === '/schools' || pathname.startsWith('/schools/')) {
        return sendHtml(res, renderView('schools/index.blade.php', {}, authUser));
    }
    if (pathname === '/pod-audit' || pathname.startsWith('/pod-audit/')) {
        return sendHtml(res, renderView('pod-audit/index.blade.php', {}, authUser));
    }
    if (pathname === '/iar-custody' || pathname.startsWith('/iar-custody/')) {
        return sendHtml(res, renderView('iar-custody/index.blade.php', {}, authUser));
    }
    if (pathname === '/fleet' || pathname === '/vehicles' || pathname.startsWith('/vehicles/')) {
        return sendHtml(res, renderView('fleet/index.blade.php', {}, authUser));
    }
    if (pathname === '/maintenance' || pathname.startsWith('/maintenance/')) {
        return sendHtml(res, renderView('fleet/maintenance.blade.php', {}, authUser));
    }
    const driverManifestMatch = pathname.match(/^\/drivers\/(\d+)\/shipments$/);
    if (driverManifestMatch) {
        return sendHtml(res, renderView('fleet/driver-shipments.blade.php', { driverId: driverManifestMatch[1] }, authUser));
    }
    if (pathname === '/drivers' || pathname.startsWith('/drivers/')) {
        return sendHtml(res, renderView('fleet/drivers.blade.php', {}, authUser));
    }

    sendHtml(res, '<h1>404 Not Found</h1><p><a href="/dashboard">Return to Dashboard</a></p>', 404);
}

// =========================================================================
// Boot Sequence
// =========================================================================
async function bootstrap() {
    console.log('=================================================================');
    console.log('🚀 Bootstrapping GKE Logistics Hub v2.5 (Cloud-DB & 9,734 Schools)');
    await db.initSchema();
    ensureMockPodPhotos();
    await db.seedDefaultUsers();

    // Auto-import deped_schools.xlsx (9,734 schools + checklists + 6 regional status sheets)
    const schoolCount = Number((await db.get('SELECT COUNT(*) as c FROM schools'))?.c || 0);
    const checklistCount = Number((await db.get('SELECT COUNT(*) as c FROM item_checklists'))?.c || 0);
    if (schoolCount < 9000 || checklistCount === 0) {
        const excelPath = locateDefaultExcel();
        if (excelPath) {
            console.log(`📊 Auto-importing DepEd Masterlist from: ${excelPath}`);
            const stats = await importWorkbookBuffer(excelPath);
            console.log(`✅ Imported ${stats.schoolsUpserted} schools, ${stats.regionalStatusesParsed} regional statuses, ${stats.checklistItemsImported} checklist items in ${stats.elapsedMs}ms!`);
        } else {
            console.warn('⚠️ deped_schools.xlsx not found locally; upload via Web Admin portal.');
        }
    } else {
        console.log(`✅ Database already populated with ${schoolCount.toLocaleString()} DepEd schools & ${checklistCount} checklist items.`);
    }

    // Sync updatedSME.pdf regional delivery statuses, remarks & authorization columns if not yet applied
    const doneCount = Number((await db.get("SELECT COUNT(*) as c FROM schools WHERE delivery_status IN ('Done','Delivered','Completed')"))?.c || 0);
    const authCount = Number((await db.get("SELECT COUNT(*) as c FROM schools WHERE COALESCE(\"authorization\",'') != ''"))?.c || 0);
    if (doneCount < 1000 || authCount < 20) {
        const smeStats = await syncUpdatedSmeJson();
        console.log(`✅ Synced updatedSME.pdf snapshot: ${smeStats.synced} updated, ${smeStats.inserted} inserted.`);
    }

    await db.seedOperationalDemoData();

    const server = http.createServer((req, res) => {
        handleRequest(req, res).catch(err => {
            console.error('[Server Error]', err);
            if (!res.headersSent) {
                sendJson(res, { error: 'Internal Server Error', details: err.message }, 500);
            }
        });
    });

    server.listen(PORT, HOST, () => {
        console.log(`=================================================================`);
        console.log(`✅ GKE Logistics Hub Running on http://127.0.0.1:${PORT}`);
        console.log(`🔐 Role-Based Login:   http://127.0.0.1:${PORT}/login`);
        console.log(`📊 Multi-Region Dash:  http://127.0.0.1:${PORT}/dashboard`);
        console.log(`👥 Users & Cloud DB:   http://127.0.0.1:${PORT}/admin/users`);
        console.log(`🗺️  OSRM Route Planner: http://127.0.0.1:${PORT}/routes`);
        console.log(`📱 Field Driver PWA:   http://127.0.0.1:${PORT}/driver/pwa`);
        console.log(`📄 2-Page PDF Collage: http://127.0.0.1:${PORT}/reports/pdf-collage/1`);
        console.log(`🗄️  Database Engine:    ${db.connectionInfo}`);
        console.log(`=================================================================`);
    });
}

bootstrap().catch(err => {
    console.error('Fatal startup error:', err);
    process.exit(1);
});
