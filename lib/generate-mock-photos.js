/**
 * Generates crisp, strictly valid XML/SVG printable photographic assets for any DepEd school delivery:
 * - Page 1: 4 Watermarked Delivery & Wet-Ink Signing Photos (GKE Emblem, Mini OSM Pin & GPS/Timestamp metadata)
 * - Page 2: 3 Physical Signatory / Inspector ID Card Photos (PRC ID, UMID, DepEd ID) photographed over IAR document
 *
 * All dynamic text is strictly XML-escaped (escXml) and encoded as URL-safe SVG Data URIs
 * (data:image/svg+xml;charset=utf-8,...) via encodeURIComponent so browsers never fail XML parsing.
 */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { formatAssignedLots, parseJsonSafe, sortLotKeys } from './db.js';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const OUT_DIR = path.resolve(__dirname, '..', 'public', 'assets', 'pod-mock');

export function escXml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

export function svgToDataUri(svg) {
    return `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg).replace(/'/g, '%27')}`;
}

function truncateText(str, maxLen) {
    const s = String(str || '').trim();
    if (s.length <= maxLen) return s;
    return `${s.slice(0, maxLen - 1)}…`;
}

function formatRegionDisplay(region) {
    const r = String(region || 'Region XII').trim();
    if (/^region\s*xii$/i.test(r)) return 'SOCCSKSARGEN (Region XII)';
    if (/^region\s*xi$/i.test(r)) return 'Davao Region (Region XI)';
    if (/^region\s*viii$/i.test(r)) return 'Eastern Visayas (Region VIII)';
    if (/^region\s*vii$/i.test(r)) return 'Central Visayas (Region VII)';
    if (/^region\s*vi$/i.test(r)) return 'Western Visayas (Region VI)';
    if (/^caraga/i.test(r)) return 'CARAGA Region (Region XIII)';
    return r;
}

function formatShortDate(rawDate) {
    const s = String(rawDate || '').trim();
    if (!s) return '10/27/26';
    const isoMatch = s.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (isoMatch) {
        return `${isoMatch[2]}/${isoMatch[3]}/${isoMatch[1].slice(2)}`;
    }
    return truncateText(s, 14);
}

function buildSchoolContext(school = null, delivery = null) {
    const s = school || {};
    const d = delivery || {};
    const schoolId = String(s.school_id || '130774').trim();
    const schoolName = String(s.school_name || 'New Buenavista Elementary School').trim();
    const schoolNameUpper = schoolName.toUpperCase();
    const region = String(s.region || 'Region XII').trim();
    const regionDisplay = formatRegionDisplay(region);
    const division = String(s.division || 'South Cotabato').trim();
    const municipality = String(s.municipality || 'Surallah').trim();
    const contractNo = String(s.contract_no || '2025-BLR4(001)-BVI-CB002-C171, C173 & C174').trim();
    const lotNo = formatAssignedLots(s);
    const shortLots = lotNo.replace(/^LOT\s*NO\.?\s*/i, 'LOT ');

    const allocMap = parseJsonSafe(s.lot_allocations, {});
    const dynamicEntries = sortLotKeys(Object.keys(allocMap || {}))
        .map(k => ({ key: k, qty: Number(allocMap[k] || 0) }))
        .filter(e => e.qty > 0);

    const lot2 = Number(s.lot2_carton || 0);
    const lot9 = Number(s.lot9_carton || 0);
    const lot11 = Number(s.lot11_carton || 0);
    const dynamicSum = dynamicEntries.reduce((sum, e) => sum + e.qty, 0);
    const totalCartons = Number(d.total_cartons || s.total_cartons || dynamicSum || (lot2 + lot9 + lot11) || 0);
    const boxSlots = dynamicEntries.length > 0
        ? dynamicEntries.slice(0, 3)
        : [
            { key: 'LOT 2', qty: lot2 > 0 ? lot2 : Math.max(1, Math.round(totalCartons * 0.26)) },
            { key: 'LOT 9', qty: lot9 > 0 ? lot9 : Math.max(1, Math.round(totalCartons * 0.41)) },
            { key: 'LOT 11', qty: lot11 > 0 ? lot11 : Math.max(1, totalCartons - Math.round(totalCartons * 0.67)) }
        ];

    const latNum = Number(s.latitude);
    const lngNum = Number(s.longitude);
    const altNum = Number(s.altitude_m);
    const lat = Number.isFinite(latNum) && latNum !== 0 ? latNum : 6.375812;
    const lng = Number.isFinite(lngNum) && lngNum !== 0 ? lngNum : 124.743120;
    const baseAlt = Number.isFinite(altNum) && altNum > 0 ? altNum : 85.0;

    const isSeededDemo = schoolId === '130774';
    const receiverName = String(
        d.recipient_name || s.received_by || s.contact_person || (isSeededDemo ? 'Berlyn C. Malones' : 'School Property Custodian')
    ).trim();
    const receiverPosition = String(
        d.recipient_designation || s.received_position || s.contact_position || (isSeededDemo ? 'Teacher V / School Head' : 'Property Custodian / School Head')
    ).trim();
    const receiverContact = String(
        d.recipient_contact || s.received_contact || s.contact_number || ''
    ).trim();

    const dateRaw = s.date_received || (d.delivered_at ? String(d.delivered_at).slice(0, 10) : '2026-10-27');
    const shortDate = formatShortDate(dateRaw);

    const plateMap = {
        'Region XII': 'LAU 3764',
        'Region VII': 'JAG 4512',
        'Region XI': 'DEF 9012',
        'Region VI': 'GHI 3456',
        'Region VIII': 'KLM 7810',
        'CARAGA Region': 'NOP 5521'
    };
    const truckPlate = plateMap[region] || 'LAU 3764';
    const iarNo = isSeededDemo
        ? 'IAR-2025-BLR4-C171-48283'
        : `IAR-2025-BLR4-${schoolId}`;

    const inspector1Name = isSeededDemo ? 'PANAGUITON, FLOREFES N.' : `INSPECTOR 1 (${truncateText(municipality.toUpperCase(), 14)})`;
    const inspector1Reg = isSeededDemo ? '1048535' : `PRC-${schoolId}`;
    const inspector2Name = isSeededDemo ? 'ANTONINO, ELIZABETH O.' : `INSPECTOR 2 (${truncateText(division.toUpperCase(), 14)})`;
    const inspector2Crn = isSeededDemo ? '006-0089-9187-7' : `006-${schoolId.slice(0, 4)}-${schoolId.slice(-4)}`;
    const custodianCardName = isSeededDemo
        ? 'MALONES, BERLYN C.'
        : truncateText(receiverName.toUpperCase(), 26);
    const custodianEmpNo = isSeededDemo ? '4746258' : `DEPED-${schoolId}`;

    return {
        schoolId,
        schoolName,
        schoolNameUpper,
        region,
        regionUpper: region.toUpperCase(),
        regionDisplay,
        division,
        divisionUpper: division.toUpperCase(),
        municipality,
        municipalityUpper: municipality.toUpperCase(),
        contractNo,
        lotNo,
        shortLots,
        totalCartons,
        boxSlots,
        lat,
        lng,
        baseAlt,
        receiverName,
        receiverNameUpper: receiverName.toUpperCase(),
        receiverPosition,
        receiverPositionUpper: receiverPosition.toUpperCase(),
        receiverContact,
        shortDate,
        truckPlate,
        iarNo,
        inspector1Name,
        inspector1Reg,
        inspector2Name,
        inspector2Crn,
        custodianCardName,
        custodianEmpNo
    };
}

function deliveryWatermarkSvg({ title, subtitle, sceneSvg, timestamp, alt, speed, bgTop, bgBottom, ctx }) {
    const muniDiv = truncateText(`${ctx.municipality}, ${ctx.division}`, 36);
    const contractShort = truncateText(ctx.contractNo, 44);
    const footerLine = truncateText(`SCHOOL ID: ${ctx.schoolId} • ${ctx.shortLots}`, 46);
    const schoolStamp = truncateText(`${ctx.schoolNameUpper}`, 46);

    return `<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 900" width="1200" height="900">
  <defs>
    <linearGradient id="sky" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0%" stop-color="${escXml(bgTop)}"/>
      <stop offset="100%" stop-color="${escXml(bgBottom)}"/>
    </linearGradient>
    <linearGradient id="ground" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0%" stop-color="#475569"/>
      <stop offset="100%" stop-color="#1e293b"/>
    </linearGradient>
    <filter id="txtShadow" x="-10%" y="-10%" width="130%" height="130%">
      <feDropShadow dx="2" dy="2" stdDeviation="2.5" flood-color="#000000" flood-opacity="0.9"/>
    </filter>
  </defs>

  <!-- Photographic Scene Backdrop -->
  <rect width="1200" height="580" fill="url(#sky)"/>
  <rect y="560" width="1200" height="340" fill="url(#ground)"/>
  ${sceneSvg}

  <!-- Subtle Photo Vignette -->
  <rect width="1200" height="900" fill="none" stroke="rgba(0,0,0,0.35)" stroke-width="14"/>

  <!-- Top-Left Scene Stamp -->
  <rect x="24" y="24" rx="8" ry="8" width="520" height="62" fill="rgba(15,23,42,0.78)"/>
  <text x="42" y="51" fill="#34d399" font-family="Arial, sans-serif" font-size="18" font-weight="bold">${escXml(title)}</text>
  <text x="42" y="74" fill="#e2e8f0" font-family="Arial, sans-serif" font-size="14">${escXml(truncateText(subtitle, 62))}</text>

  <!-- TOP-RIGHT: GKE Trucking Services Circular Emblem -->
  <g transform="translate(1095, 105)">
    <circle r="72" fill="#0e265c" stroke="#ffffff" stroke-width="5"/>
    <circle r="62" fill="none" stroke="#60a5fa" stroke-width="2" stroke-dasharray="6,4"/>
    <text x="0" y="-12" text-anchor="middle" fill="#ffffff" font-family="Arial, sans-serif" font-size="30" font-weight="900">GKE</text>
    <text x="0" y="12" text-anchor="middle" fill="#93c5fd" font-family="Arial, sans-serif" font-size="11" font-weight="bold">TRUCKING SERVICES</text>
    <text x="0" y="30" text-anchor="middle" fill="#e2e8f0" font-family="Arial, sans-serif" font-size="10" font-weight="bold">DEPED LOGISTICS</text>
  </g>

  <!-- BOTTOM-LEFT: Mini OSM Map Pin Thumbnail -->
  <g transform="translate(28, 720)">
    <rect width="215" height="150" rx="8" fill="#f8fafc" stroke="#0e265c" stroke-width="4"/>
    <rect x="8" y="8" width="199" height="114" fill="#dbeafe"/>
    <!-- Roads on mini OSM -->
    <path d="M8 70 Q75 50 130 80 T207 45" fill="none" stroke="#ffffff" stroke-width="8"/>
    <path d="M8 70 Q75 50 130 80 T207 45" fill="none" stroke="#f59e0b" stroke-width="3"/>
    <path d="M95 8 L113 122" fill="none" stroke="#ffffff" stroke-width="6"/>
    <!-- Red Pin -->
    <circle cx="108" cy="64" r="11" fill="#dc2626" stroke="#ffffff" stroke-width="3"/>
    <circle cx="108" cy="64" r="3.5" fill="#ffffff"/>
    <text x="107" y="140" text-anchor="middle" fill="#0e265c" font-family="Arial, sans-serif" font-size="12.5" font-weight="bold">${escXml(`OSM: ${ctx.lat.toFixed(4)}, ${ctx.lng.toFixed(4)}`)}</text>
  </g>

  <!-- BOTTOM-RIGHT: Clean White-Outlined Metadata Block (REGION 12-COLLAGE.pdf) -->
  <g filter="url(#txtShadow)" font-family="Arial, Helvetica, sans-serif" font-size="22" font-weight="bold" fill="#ffffff" text-anchor="end">
    <text x="1172" y="644" font-size="20" fill="#fde047">${escXml(schoolStamp)}</text>
    <text x="1172" y="672">${escXml(timestamp)}</text>
    <text x="1172" y="700">${escXml(muniDiv)}</text>
    <text x="1172" y="728">${escXml(ctx.regionDisplay)}</text>
    <text x="1172" y="756">${escXml(`Altitude:${alt}msnm • Speed:${speed}km/h • AIST`)}</text>
    <text x="1172" y="784">${escXml(`${ctx.truckPlate} • METRO MOBILIA CORPORATION'S`)}</text>
    <text x="1172" y="814" font-size="17" fill="#e2e8f0">${escXml(`CONTRACT: ${contractShort}`)}</text>
    <text x="1172" y="846" font-size="20" fill="#bfdbfe">${escXml(footerLine)}</text>
  </g>
</svg>`;
}

function idPhotoSvg({ accent, headerTitle, subHeader, roleBadge, fullName, line1, line2, line3, footer, docNo, tilt, ctx }) {
    const iarHeader = `INSPECTION AND ACCEPTANCE REPORT (IAR) — DEPED ${ctx.regionUpper}`;
    const iarEntity = truncateText(`Entity Name: DEPARTMENT OF EDUCATION • School ID: ${ctx.schoolId} • ${ctx.schoolName}`, 95);
    const iarContract = truncateText(`Contract No: ${ctx.contractNo} • ${ctx.lotNo} • Wet-Ink Verification Photo`, 95);
    const captureStamp = `CAPTURED: ${ctx.shortDate} • ID ${ctx.schoolId}`;

    return `<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 960 640" width="960" height="640">
  <defs>
    <linearGradient id="deskBg" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0%" stop-color="#e7e5e4"/>
      <stop offset="100%" stop-color="#d6d3d1"/>
    </linearGradient>
    <filter id="cardShadow" x="-10%" y="-10%" width="130%" height="130%">
      <feDropShadow dx="6" dy="10" stdDeviation="10" flood-color="#0f172a" flood-opacity="0.35"/>
    </filter>
  </defs>

  <!-- Background: Physical IAR paper lying on school custodian wooden desk -->
  <rect width="960" height="640" fill="url(#deskBg)"/>
  <rect x="35" y="25" width="890" height="590" fill="#ffffff" stroke="#cbd5e1" stroke-width="2"/>
  <g opacity="0.28" font-family="Arial, sans-serif" fill="#334155" font-size="13">
    <text x="65" y="65" font-weight="bold">${escXml(iarHeader)}</text>
    <line x1="65" y1="78" x2="895" y2="78" stroke="#64748b" stroke-width="1.5"/>
    <text x="65" y="102">${escXml(iarEntity)}</text>
    <text x="65" y="565">${escXml(iarContract)}</text>
    <line x1="65" y1="540" x2="895" y2="540" stroke="#64748b" stroke-width="1"/>
  </g>

  <!-- Physical ID Card Photographed on top of IAR -->
  <g transform="translate(480, 320) rotate(${escXml(tilt)}) translate(-360, -220)" filter="url(#cardShadow)">
    <rect width="720" height="440" rx="24" fill="#f8fafc" stroke="#94a3b8" stroke-width="3"/>
    <!-- Card Header Strip -->
    <path d="M0 24 Q0 0 24 0 L696 0 Q720 0 720 24 L720 105 L0 105 Z" fill="${escXml(accent)}"/>
    <!-- Republic Seal Emblem -->
    <circle cx="66" cy="54" r="30" fill="#ffffff" stroke="#facc15" stroke-width="3"/>
    <circle cx="66" cy="54" r="21" fill="${escXml(accent)}"/>
    <text x="66" y="59" text-anchor="middle" fill="#facc15" font-family="Arial, sans-serif" font-size="14" font-weight="bold">PH</text>

    <text x="112" y="42" fill="#e2e8f0" font-family="Arial, sans-serif" font-size="15" font-weight="bold">REPUBLIC OF THE PHILIPPINES</text>
    <text x="112" y="70" fill="#ffffff" font-family="Arial, sans-serif" font-size="24" font-weight="900">${escXml(headerTitle)}</text>
    <text x="112" y="92" fill="#cbd5e1" font-family="Arial, sans-serif" font-size="13" font-weight="bold">${escXml(truncateText(subHeader, 52))}</text>

    <!-- Portrait Photo Box -->
    <rect x="34" y="132" width="168" height="205" rx="10" fill="#e2e8f0" stroke="#64748b" stroke-width="2"/>
    <circle cx="118" cy="202" r="38" fill="#64748b"/>
    <path d="M58 320 Q118 250 178 320 Z" fill="#475569"/>
    <rect x="44" y="346" width="148" height="24" rx="4" fill="#0f172a"/>
    <text x="118" y="363" text-anchor="middle" fill="#ffffff" font-family="monospace" font-size="12" font-weight="bold">${escXml(truncateText(docNo, 18))}</text>

    <!-- Card Details -->
    <rect x="228" y="132" width="230" height="26" rx="13" fill="#dcfce7"/>
    <text x="343" y="150" text-anchor="middle" fill="#166534" font-family="Arial, sans-serif" font-size="12" font-weight="bold">${escXml(roleBadge)}</text>

    <text x="228" y="196" fill="#0f172a" font-family="Arial, sans-serif" font-size="23" font-weight="900">${escXml(truncateText(fullName, 28))}</text>
    <text x="228" y="232" fill="#334155" font-family="Arial, sans-serif" font-size="16" font-weight="bold">${escXml(truncateText(line1, 38))}</text>
    <text x="228" y="264" fill="#475569" font-family="monospace" font-size="15" font-weight="bold">${escXml(truncateText(line2, 38))}</text>
    <text x="228" y="296" fill="#64748b" font-family="Arial, sans-serif" font-size="14">${escXml(truncateText(line3, 44))}</text>

    <!-- Signature line on card -->
    <path d="M235 352 Q280 322 325 348 T410 338" fill="none" stroke="#1e3a8a" stroke-width="3.5" stroke-linecap="round"/>
    <line x1="228" y1="364" x2="455" y2="364" stroke="#94a3b8" stroke-width="1.5"/>
    <text x="228" y="382" fill="#64748b" font-family="Arial, sans-serif" font-size="11">SIGNATURE OF CARDHOLDER</text>

    <!-- Hologram & Barcode Strip -->
    <rect x="520" y="318" width="166" height="58" rx="6" fill="#f1f5f9" stroke="#cbd5e1"/>
    <g fill="#0f172a">
      <rect x="534" y="328" width="4" height="38"/><rect x="542" y="328" width="2" height="38"/>
      <rect x="548" y="328" width="6" height="38"/><rect x="558" y="328" width="3" height="38"/>
      <rect x="566" y="328" width="5" height="38"/><rect x="576" y="328" width="2" height="38"/>
      <rect x="582" y="328" width="7" height="38"/><rect x="594" y="328" width="3" height="38"/>
      <rect x="602" y="328" width="5" height="38"/><rect x="612" y="328" width="2" height="38"/>
      <rect x="618" y="328" width="6" height="38"/><rect x="630" y="328" width="4" height="38"/>
      <rect x="638" y="328" width="3" height="38"/><rect x="646" y="328" width="6" height="38"/>
      <rect x="658" y="328" width="2" height="38"/><rect x="664" y="328" width="5" height="38"/>
    </g>

    <!-- Bottom Card Footer -->
    <line x1="24" y1="402" x2="696" y2="402" stroke="#e2e8f0" stroke-width="1.5"/>
    <text x="360" y="425" text-anchor="middle" fill="#64748b" font-family="Arial, sans-serif" font-size="12" font-weight="bold">${escXml(footer)}</text>
  </g>

  <!-- Subtle Camera Capture Timestamp Stamp -->
  <rect x="640" y="575" rx="6" width="295" height="36" fill="rgba(15,23,42,0.82)"/>
  <text x="787" y="598" text-anchor="middle" fill="#ffffff" font-family="monospace" font-size="14" font-weight="bold">${escXml(captureStamp)}</text>
</svg>`;
}

export function buildPodPhotoSvg(slotCode, school = null, delivery = null) {
    const ctx = buildSchoolContext(school, delivery);
    const code = String(slotCode || 'DEL-1').toUpperCase();
    const gateSignName = truncateText(ctx.schoolNameUpper, 32);
    const gateSignFont = gateSignName.length > 26 ? 17 : 21;
    const gateSignSub = truncateText(`DEPED ${ctx.regionUpper} • SCHOOL ID: ${ctx.schoolId} • ${ctx.municipalityUpper}`, 48);
    const wbName = truncateText(ctx.schoolNameUpper, 26);
    const wbFont = wbName.length > 20 ? 18 : 22;
    const wbLoc = truncateText(`${ctx.municipalityUpper}, ${ctx.divisionUpper}`, 32);
    const wbLots = truncateText(`${ctx.lotNo} (${ctx.totalCartons} CTNS)`, 32);

    if (code === 'DEL-1') {
        return deliveryWatermarkSvg({
            title: 'DEL-1 • SCHOOL GATE & TRUCK',
            subtitle: `${ctx.schoolName} • ID ${ctx.schoolId} • ${ctx.truckPlate}`,
            timestamp: `${ctx.shortDate} 9:26 AM`,
            alt: (ctx.baseAlt + 1.2).toFixed(1),
            speed: '1.9',
            bgTop: '#1d4ed8',
            bgBottom: '#93c5fd',
            ctx,
            sceneSvg: `
                <!-- School Archway & Signage -->
                <rect x="140" y="210" width="520" height="350" fill="#fef3c7" stroke="#92400e" stroke-width="6"/>
                <rect x="170" y="245" width="460" height="90" rx="8" fill="#1e3a8a" stroke="#facc15" stroke-width="4"/>
                <text x="400" y="285" text-anchor="middle" fill="#ffffff" font-family="Arial, sans-serif" font-size="${gateSignFont}" font-weight="900">${escXml(gateSignName)}</text>
                <text x="400" y="315" text-anchor="middle" fill="#fde047" font-family="Arial, sans-serif" font-size="14" font-weight="bold">${escXml(gateSignSub)}</text>
                <!-- Open Gate -->
                <rect x="260" y="360" width="280" height="200" fill="#334155"/>
                <!-- GKE Delivery Wing Van Truck -->
                <rect x="520" y="340" width="410" height="190" rx="12" fill="#f8fafc" stroke="#1e3a8a" stroke-width="6"/>
                <rect x="530" y="365" width="390" height="55" fill="#1e40af"/>
                <text x="725" y="401" text-anchor="middle" fill="#ffffff" font-family="Arial, sans-serif" font-size="24" font-weight="900">GKE TRUCKING SERVICES</text>
                <text x="725" y="455" text-anchor="middle" fill="#1e3a8a" font-family="Arial, sans-serif" font-size="17" font-weight="bold">${escXml(`DEPED EDUCATIONAL EQUIPMENT • ${ctx.truckPlate}`)}</text>
                <rect x="930" y="405" width="120" height="125" rx="12" fill="#2563eb" stroke="#1e3a8a" stroke-width="5"/>
                <rect x="960" y="422" width="75" height="48" rx="6" fill="#bfdbfe"/>
                <circle cx="620" cy="545" r="36" fill="#0f172a" stroke="#cbd5e1" stroke-width="6"/>
                <circle cx="850" cy="545" r="36" fill="#0f172a" stroke="#cbd5e1" stroke-width="6"/>
                <circle cx="995" cy="545" r="36" fill="#0f172a" stroke="#cbd5e1" stroke-width="6"/>
            `
        });
    }

    if (code === 'DEL-2') {
        return deliveryWatermarkSvg({
            title: 'DEL-2 • CARGO UNLOADING & WHITEBOARD',
            subtitle: `${ctx.totalCartons} Cartons (${ctx.lotNo}) Unloaded at ${ctx.schoolName}`,
            timestamp: `${ctx.shortDate} 9:24 AM`,
            alt: (ctx.baseAlt - 1.3).toFixed(1),
            speed: '0.0',
            bgTop: '#0f766e',
            bgBottom: '#99f6e4',
            ctx,
            sceneSvg: `
                <!-- Cargo Bay & Stacked DepEd Cartons -->
                <rect x="110" y="230" width="490" height="330" rx="8" fill="#1e293b" stroke="#475569" stroke-width="6"/>
                <rect x="145" y="340" width="125" height="95" fill="#d97706" stroke="#78350f" stroke-width="4"/>
                <text x="207" y="395" text-anchor="middle" fill="#fffbeb" font-family="Arial, sans-serif" font-size="16" font-weight="bold">${escXml(ctx.boxSlots[0]?.key || 'CARGO')}</text>
                <rect x="280" y="340" width="125" height="95" fill="#b45309" stroke="#78350f" stroke-width="4"/>
                <text x="342" y="395" text-anchor="middle" fill="#fffbeb" font-family="Arial, sans-serif" font-size="16" font-weight="bold">${escXml(ctx.boxSlots[1]?.key || 'BOX')}</text>
                <rect x="415" y="340" width="145" height="95" fill="#92400e" stroke="#451a03" stroke-width="4"/>
                <text x="487" y="395" text-anchor="middle" fill="#fffbeb" font-family="Arial, sans-serif" font-size="16" font-weight="bold">${escXml(ctx.boxSlots[2]?.key || 'VERIFIED')}</text>
                <rect x="145" y="445" width="415" height="95" fill="#b45309" stroke="#78350f" stroke-width="4"/>
                <text x="352" y="500" text-anchor="middle" fill="#fef3c7" font-family="Arial, sans-serif" font-size="20" font-weight="bold">${escXml(`DEPED BLR • ${ctx.totalCartons} CARTONS TOTAL`)}</text>
                <!-- Official School ID Whiteboard Held in Frame -->
                <rect x="645" y="265" width="390" height="240" rx="12" fill="#ffffff" stroke="#0f172a" stroke-width="10"/>
                <text x="840" y="325" text-anchor="middle" fill="#0f172a" font-family="Arial, sans-serif" font-size="${wbFont}" font-weight="900">${escXml(wbName)}</text>
                <text x="840" y="382" text-anchor="middle" fill="#1d4ed8" font-family="monospace" font-size="42" font-weight="900">${escXml(`ID: ${ctx.schoolId}`)}</text>
                <text x="840" y="428" text-anchor="middle" fill="#334155" font-family="Arial, sans-serif" font-size="16" font-weight="bold">${escXml(wbLoc)}</text>
                <text x="840" y="466" text-anchor="middle" fill="#b45309" font-family="Arial, sans-serif" font-size="16" font-weight="bold">${escXml(wbLots)}</text>
            `
        });
    }

    if (code === 'DEL-3') {
        return deliveryWatermarkSvg({
            title: 'DEL-3 • STAGING & COUNT INSIDE ROOM',
            subtitle: `Verified Inside Custodian Room • ${ctx.schoolName} (${ctx.schoolId})`,
            timestamp: `${ctx.shortDate} 9:23 AM`,
            alt: ctx.baseAlt.toFixed(1),
            speed: '2.6',
            bgTop: '#4c1d95',
            bgBottom: '#c4b5fd',
            ctx,
            sceneSvg: `
                <!-- Classroom / Custodian Room Interior -->
                <rect x="80" y="170" width="1040" height="400" fill="#f1f5f9" stroke="#94a3b8" stroke-width="4"/>
                <rect x="130" y="205" width="460" height="145" fill="#065f46" stroke="#78350f" stroke-width="8"/>
                <text x="360" y="260" text-anchor="middle" fill="#ecfdf5" font-family="Arial, sans-serif" font-size="20" font-weight="bold">PROPERTY CUSTODIAN ROOM</text>
                <text x="360" y="294" text-anchor="middle" fill="#fde047" font-family="Arial, sans-serif" font-size="15" font-weight="bold">${escXml(truncateText(`${ctx.schoolNameUpper} (${ctx.schoolId})`, 36))}</text>
                <text x="360" y="324" text-anchor="middle" fill="#a7f3d0" font-family="Arial, sans-serif" font-size="14">${escXml(`EQUIPMENT INSPECTION & COUNT • ${ctx.regionUpper}`)}</text>
                <!-- Neatly Staged Cartons -->
                <g fill="#d97706" stroke="#78350f" stroke-width="4">
                  <rect x="160" y="390" width="150" height="150"/><rect x="320" y="390" width="150" height="150"/>
                  <rect x="480" y="390" width="150" height="150"/><rect x="640" y="390" width="150" height="150"/>
                  <rect x="800" y="390" width="180" height="150"/>
                </g>
                <g fill="#fffbeb" font-family="Arial, sans-serif" font-size="16" font-weight="bold" text-anchor="middle">
                  <text x="235" y="472">${escXml(ctx.boxSlots[0] ? `${ctx.boxSlots[0].key} (${ctx.boxSlots[0].qty})` : 'CARGO')}</text>
                  <text x="395" y="472">${escXml(ctx.boxSlots[1] ? `${ctx.boxSlots[1].key} (${ctx.boxSlots[1].qty})` : 'STAGED')}</text>
                  <text x="555" y="472">${escXml(ctx.boxSlots[2] ? `${ctx.boxSlots[2].key} (${ctx.boxSlots[2].qty})` : 'COUNTED')}</text>
                  <text x="715" y="472">INSPECTED</text>
                  <text x="890" y="472">COMPLETE ✓</text>
                </g>
            `
        });
    }

    if (code === 'DEL-4') {
        return deliveryWatermarkSvg({
            title: 'DEL-4 • WET-INK IAR SIGNING',
            subtitle: `${ctx.receiverName} (${ctx.receiverPosition}) Signing IAR`,
            timestamp: `${ctx.shortDate} 9:14 AM`,
            alt: (ctx.baseAlt + 10.5).toFixed(1),
            speed: '0.0',
            bgTop: '#92400e',
            bgBottom: '#fcd34d',
            ctx,
            sceneSvg: `
                <!-- Signing Desk & Wet-Ink IAR Document -->
                <rect x="120" y="230" width="960" height="360" rx="14" fill="#78350f"/>
                <rect x="230" y="260" width="500" height="290" rx="6" fill="#ffffff" stroke="#cbd5e1" stroke-width="4"/>
                <text x="480" y="305" text-anchor="middle" fill="#0f172a" font-family="Arial, sans-serif" font-size="19" font-weight="900">INSPECTION &amp; ACCEPTANCE REPORT</text>
                <text x="480" y="335" text-anchor="middle" fill="#1d4ed8" font-family="monospace" font-size="14" font-weight="bold">${escXml(`${ctx.iarNo} • COMPLETE [✓]`)}</text>
                <line x1="265" y1="355" x2="695" y2="355" stroke="#94a3b8" stroke-width="2"/>
                <text x="270" y="384" fill="#334155" font-family="Arial, sans-serif" font-size="13.5">${escXml(truncateText(`School: ${ctx.schoolName} (${ctx.schoolId})`, 52))}</text>
                <text x="270" y="408" fill="#334155" font-family="Arial, sans-serif" font-size="13.5">${escXml(truncateText(`Location: ${ctx.municipality}, ${ctx.division} • ${ctx.region}`, 52))}</text>
                <text x="270" y="432" fill="#334155" font-family="Arial, sans-serif" font-size="13.5">${escXml(truncateText(`Lots Received: ${ctx.lotNo} (${ctx.totalCartons} Cartons)`, 52))}</text>
                <!-- Wet-ink blue signature -->
                <path d="M310 495 Q365 445 415 485 T535 468 T625 488" fill="none" stroke="#1d4ed8" stroke-width="5" stroke-linecap="round"/>
                <line x1="270" y1="510" x2="690" y2="510" stroke="#0f172a" stroke-width="2"/>
                <text x="480" y="534" text-anchor="middle" fill="#0f172a" font-family="Arial, sans-serif" font-size="13" font-weight="bold">${escXml(truncateText(`${ctx.receiverNameUpper} • ${ctx.receiverPositionUpper}`, 48))}</text>
                <!-- Verification Stamp -->
                <g transform="translate(880, 395) rotate(-12)">
                  <rect x="-100" y="-42" width="200" height="84" rx="10" fill="none" stroke="#10b981" stroke-width="6"/>
                  <text x="0" y="-4" text-anchor="middle" fill="#10b981" font-family="Arial, sans-serif" font-size="22" font-weight="900">WET-INK SIGNED</text>
                  <text x="0" y="24" text-anchor="middle" fill="#34d399" font-family="monospace" font-size="14" font-weight="bold">3 CARBONLESS COPIES</text>
                </g>
            `
        });
    }

    if (code === 'ID-1') {
        return idPhotoSvg({
            accent: '#1e3a8a',
            headerTitle: 'PRC PROFESSIONAL ID',
            subHeader: `PROFESSIONAL REGULATION COMMISSION • ${ctx.regionUpper}`,
            roleBadge: 'INSPECTOR 1 • VERIFIED',
            fullName: ctx.inspector1Name,
            line1: 'PROFESSIONAL TEACHER • INSPECTION TEAM',
            line2: `REG. NO.: ${ctx.inspector1Reg}`,
            line3: `${ctx.schoolName} (${ctx.schoolId}) • ${ctx.region}`,
            footer: 'REPUBLIC OF THE PHILIPPINES • PROFESSIONAL IDENTIFICATION CARD',
            docNo: `PRC-${ctx.inspector1Reg.replace(/^PRC-/, '')}`,
            tilt: -1.5,
            ctx
        });
    }

    if (code === 'ID-2') {
        return idPhotoSvg({
            accent: '#92400e',
            headerTitle: 'PHILIPPINES UMID CARD',
            subHeader: `UNIFIED MULTI-PURPOSE ID • ${ctx.divisionUpper}`,
            roleBadge: 'INSPECTOR 2 • VERIFIED',
            fullName: ctx.inspector2Name,
            line1: 'TEACHER / PROPERTY INSPECTOR',
            line2: `CRN: ${ctx.inspector2Crn}`,
            line3: `${ctx.municipality}, ${ctx.division} • ${ctx.region}`,
            footer: 'UNIFIED MULTI-PURPOSE IDENTIFICATION CARD • REPUBLIC OF THE PHILIPPINES',
            docNo: `CRN-${ctx.schoolId}`,
            tilt: 1.2,
            ctx
        });
    }

    // ID-3 (School Head / Custodian DepEd ID)
    return idPhotoSvg({
        accent: '#9f1239',
        headerTitle: 'DEPED OFFICIAL ID',
        subHeader: `KAGAWARAN NG EDUKASYON • ${ctx.regionUpper}`,
        roleBadge: 'SCHOOL HEAD / CUSTODIAN',
        fullName: ctx.custodianCardName,
        line1: ctx.receiverPositionUpper,
        line2: `EMP. NO.: ${ctx.custodianEmpNo}`,
        line3: `${ctx.schoolName} (${ctx.schoolId}) • Div. of ${ctx.division}`,
        footer: 'DEPARTMENT OF EDUCATION • OFFICIAL EMPLOYEE IDENTIFICATION CARD',
        docNo: `ID-${ctx.schoolId}`,
        tilt: -0.8,
        ctx
    });
}

export function buildDynamicPodPhotoDataUri(slotCode, school = null, delivery = null) {
    return svgToDataUri(buildPodPhotoSvg(slotCode, school, delivery));
}

export function buildDynamicSchoolPodPhotos(school = null, delivery = null) {
    const ctx = buildSchoolContext(school, delivery);
    return {
        deliveryPhotos: [
            {
                slot_code: 'DEL-1',
                slot_label: `School Gate & Signage with Delivery Truck — ${ctx.schoolName} (${ctx.schoolId})`,
                watermarked_path: buildDynamicPodPhotoDataUri('DEL-1', school, delivery)
            },
            {
                slot_code: 'DEL-2',
                slot_label: `Unloading & Cargo Boxes with School ID Whiteboard (${ctx.schoolId} • ${ctx.lotNo})`,
                watermarked_path: buildDynamicPodPhotoDataUri('DEL-2', school, delivery)
            },
            {
                slot_code: 'DEL-3',
                slot_label: `Equipment Staging & Count Inside Custodian Room — ${ctx.schoolName}`,
                watermarked_path: buildDynamicPodPhotoDataUri('DEL-3', school, delivery)
            },
            {
                slot_code: 'DEL-4',
                slot_label: `School Head / Custodian Wet-Ink Signing of IAR — ${ctx.receiverName}`,
                watermarked_path: buildDynamicPodPhotoDataUri('DEL-4', school, delivery)
            }
        ],
        idPhotos: [
            {
                slot_code: 'ID-1',
                slot_label: `Inspector 1 Official ID (PRC Teacher ID) — ${ctx.schoolName} (${ctx.schoolId})`,
                watermarked_path: buildDynamicPodPhotoDataUri('ID-1', school, delivery)
            },
            {
                slot_code: 'ID-2',
                slot_label: `Inspector 2 Official ID (Philippines UMID) — ${ctx.municipality}, ${ctx.division}`,
                watermarked_path: buildDynamicPodPhotoDataUri('ID-2', school, delivery)
            },
            {
                slot_code: 'ID-3',
                slot_label: `School Head / Custodian Official ID (DepEd ID) — ${ctx.receiverName}`,
                watermarked_path: buildDynamicPodPhotoDataUri('ID-3', school, delivery)
            }
        ]
    };
}

export function ensureMockPodPhotos() {
    if (!fs.existsSync(OUT_DIR)) fs.mkdirSync(OUT_DIR, { recursive: true });

    const defaultSchool = {
        school_id: '130774',
        school_name: 'New Buenavista Elementary School',
        region: 'Region XII',
        division: 'South Cotabato',
        municipality: 'Surallah',
        latitude: 6.375812,
        longitude: 124.743120,
        altitude_m: 309.0,
        contract_no: '2025-BLR4(001)-BVI-CB002-C171, C173 & C174',
        lot_no: 'LOT NO. 2, 9 & 11',
        lot2_carton: 7,
        lot9_carton: 11,
        lot11_carton: 9,
        total_cartons: 27,
        received_by: 'Berlyn C. Malones',
        received_position: 'Teacher V / School Head',
        date_received: '2026-10-27'
    };

    const files = {
        'del-1-gate.svg': buildPodPhotoSvg('DEL-1', defaultSchool),
        'del-2-unloading.svg': buildPodPhotoSvg('DEL-2', defaultSchool),
        'del-3-staging.svg': buildPodPhotoSvg('DEL-3', defaultSchool),
        'del-4-signing.svg': buildPodPhotoSvg('DEL-4', defaultSchool),
        'id-1-prc.svg': buildPodPhotoSvg('ID-1', defaultSchool),
        'id-2-umid.svg': buildPodPhotoSvg('ID-2', defaultSchool),
        'id-3-deped.svg': buildPodPhotoSvg('ID-3', defaultSchool)
    };

    // Always overwrite so any previously broken unescaped SVG files are fixed on boot
    for (const [name, svg] of Object.entries(files)) {
        const dest = path.join(OUT_DIR, name);
        fs.writeFileSync(dest, svg, 'utf8');
    }
}
