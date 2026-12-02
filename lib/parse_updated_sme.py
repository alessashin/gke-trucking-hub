#!/usr/bin/env python3
"""
Extracts all 6 regional delivery status sheets (Region VI, VII, VIII, XI, XII, CARAGA Region)
from updatedSME.pdf with exact (x, y) row alignment, including:
- school_id, school_name, municipality, division
- received_by, date_received, received_position, received_contact
- lot2_auth, lot7_auth, lot9_auth, lot11_auth
- delivery_status (Done / Pending), remarks, authorization

Outputs database/updated_sme_sync.json for direct SQLite / Cloud DB synchronization.
"""
import json
import os
import re
import sys
import zlib
from collections import defaultdict

ROOT_DIR = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
PDF_PATH = os.path.join(ROOT_DIR, 'updatedSME.pdf')
OUT_PATH = os.path.join(ROOT_DIR, 'database', 'updated_sme_sync.json')


def parse_pdf_objects(raw_bytes):
    objs = {}
    for m in re.finditer(rb'(\d+)\s+0\s+obj\b(.*?)endobj', raw_bytes, re.S):
        objs[int(m.group(1))] = m.group(2)
    return objs


def get_stream(objs, num):
    m = re.search(rb'stream\r?\n(.*?)\r?\nendstream', objs[num], re.S)
    if not m:
        return b''
    raw = m.group(1)
    try:
        return zlib.decompress(raw)
    except Exception:
        return raw


def parse_cmap(text_bytes):
    txt = text_bytes.decode('latin1', 'ignore')
    cmap = {}
    for blk in re.findall(r'beginbfchar(.*?)endbfchar', txt, re.S):
        for a, b in re.findall(r'<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>', blk):
            cmap[int(a, 16)] = bytes.fromhex(b).decode('utf-16-be', 'ignore')
    for blk in re.findall(r'beginbfrange(.*?)endbfrange', txt, re.S):
        for m in re.finditer(
            r'<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*(<([0-9A-Fa-f]+)>|\[([^\]]+)\])',
            blk,
        ):
            s, e = int(m.group(1), 16), int(m.group(2), 16)
            if m.group(4):
                base = int(m.group(4), 16)
                for i, c in enumerate(range(s, e + 1)):
                    cmap[c] = chr(base + i)
            elif m.group(5):
                for c, v in zip(range(s, e + 1), re.findall(r'<([0-9A-Fa-f]+)>', m.group(5))):
                    cmap[c] = bytes.fromhex(v).decode('utf-16-be', 'ignore')
    return cmap


def unescape_pdf_str(s):
    out = bytearray()
    i = 0
    n = len(s)
    while i < n:
        c = s[i]
        if c == 92 and i + 1 < n:
            nx = s[i + 1]
            if nx == ord('n'):
                out.append(10); i += 2
            elif nx == ord('r'):
                out.append(13); i += 2
            elif nx == ord('t'):
                out.append(9); i += 2
            elif nx == ord('b'):
                out.append(8); i += 2
            elif nx == ord('f'):
                out.append(12); i += 2
            elif nx in (40, 41, 92):
                out.append(nx); i += 2
            elif 48 <= nx <= 55:
                oc = bytes([nx]); i += 2
                for _ in range(2):
                    if i < n and 48 <= s[i] <= 55:
                        oc += bytes([s[i]]); i += 1
                    else:
                        break
                out.append(int(oc, 8) & 0xFF)
            else:
                out.append(nx); i += 2
        else:
            out.append(c); i += 1
    return bytes(out)


def clean_text(s):
    return re.sub(r'\s+', ' ', str(s or '')).strip()


def extract_all():
    if not os.path.exists(PDF_PATH):
        print(f'ERROR: {PDF_PATH} not found', file=sys.stderr)
        sys.exit(1)

    data = open(PDF_PATH, 'rb').read()
    objs = parse_pdf_objects(data)

    font_cmaps = {}
    for num, b in objs.items():
        m = re.search(rb'/ToUnicode\s+(\d+)\s+0\s+R', b)
        if m:
            font_cmaps[num] = parse_cmap(get_stream(objs, int(m.group(1))))

    page_map = {}
    for num, b in objs.items():
        if re.search(rb'/Type\s*/Page\b', b) and not re.search(rb'/Type\s*/Pages\b', b):
            cm = re.search(rb'/Contents\s+(\d+)\s+0\s+R', b)
            rm = re.search(rb'/Resources\s+(\d+)\s+0\s+R', b)
            rb_ = objs[int(rm.group(1))] if rm else b
            fmap = {}
            fm = re.search(rb'/Font\s*<<(.*?)>>', rb_, re.S)
            if fm:
                for fn, fo in re.findall(rb'/(\w+)\s+(\d+)\s+0\s+R', fm.group(1)):
                    fmap[fn.decode()] = font_cmaps.get(int(fo), {})
            if cm:
                page_map[num] = (int(cm.group(1)), fmap)

    def collect_pages(n):
        b = objs[n]
        if re.search(rb'/Type\s*/Pages\b', b):
            km = re.search(rb'/Kids\s*\[(.*?)\]', b, re.S)
            out = []
            for k in re.findall(rb'(\d+)\s+0\s+R', km.group(1)):
                out.extend(collect_pages(int(k)))
            return out
        return [n]

    root = [n for n, b in objs.items() if re.search(rb'/Type\s*/Pages\b', b) and b'/Parent' not in b][0]
    order = collect_pages(root)

    def page_items(pno):
        cnum, fmap = page_map[order[pno - 1]]
        raw = get_stream(objs, cnum)
        res = []
        for m in re.finditer(rb'BT\b(.*?)\bET', raw, re.S):
            blk = m.group(1)
            fm = re.search(rb'/(\w+)\s+[\d.]+\s+Tf', blk)
            tm = re.search(
                rb'([\d.-]+)\s+([\d.-]+)\s+([\d.-]+)\s+([\d.-]+)\s+([\d.-]+)\s+([\d.-]+)\s+Tm',
                blk,
            )
            if not fm or not tm:
                continue
            x, y = float(tm.group(5)), float(tm.group(6))
            cmap = fmap.get(fm.group(1).decode(), {})
            parts = []
            i = 0
            nb = len(blk)
            while i < nb:
                if blk[i] == 40:
                    d = 1
                    j = i + 1
                    while j < nb and d > 0:
                        if blk[j] == 92:
                            j += 2
                            continue
                        if blk[j] == 40:
                            d += 1
                        elif blk[j] == 41:
                            d -= 1
                        j += 1
                    raw_s = unescape_pdf_str(blk[i + 1:j - 1])
                    parts.append(''.join(cmap.get((raw_s[k] << 8) | raw_s[k + 1], '') for k in range(0, len(raw_s) - 1, 2)))
                    i = j
                else:
                    i += 1
            t = clean_text(''.join(parts))
            if t:
                res.append((x, y, t))
        return res

    # Sheet definitions: (region_name, page_start, page_end, column_specs)
    # column_specs: list of (field_name, x_min, x_max)
    # Note: Region XII repeats the header row (y < 36) on every page; skip header y < 38 on all sheets!
    sheets = [
        (
            'Region VI',
            23, 115,
            [
                ('no', 0, 42),
                ('school_id', 42, 115),
                ('school_name', 115, 340),
                ('municipality', 340, 495),
                ('division', 495, 600),
                ('received_by', 600, 795),
                ('date_received', 795, 920),
                ('received_position', 920, 1055),
                ('received_contact', 1055, 1190),
                ('lot2_auth', 1190, 1295),
                ('lot9_auth', 1295, 1400),
                ('lot11_auth', 1400, 1500),
                ('delivery_status', 1500, 1615),
                ('remarks', 1615, 1775),
                ('authorization', 1775, 2600),
            ],
            38.0,
        ),
        (
            'Region VII',
            116, 165,
            [
                ('no', 0, 58),
                ('school_id', 58, 160),
                ('school_name', 160, 395),
                ('municipality', 395, 520),
                ('division', 520, 645),
                ('received_by', 645, 810),
                ('date_received', 810, 892),
                ('received_position', 892, 975),
                ('received_contact', 975, 1085),
                ('lot2_auth', 1085, 1168),
                ('lot9_auth', 1168, 1252),
                ('lot11_auth', 1252, 1330),
                ('delivery_status', 1330, 1440),
                ('remarks', 1440, 1565),
                ('authorization', 1565, 2400),
            ],
            46.0,
        ),
        (
            'Region VIII',
            191, 240,
            [
                ('no', 0, 48),
                ('school_id', 48, 125),
                ('school_name', 125, 320),
                ('municipality', 320, 445),
                ('division', 445, 535),
                ('received_by', 535, 665),
                ('date_received', 665, 755),
                ('received_position', 755, 840),
                ('received_contact', 840, 950),
                ('lot2_auth', 950, 1035),
                ('lot9_auth', 1035, 1118),
                ('lot11_auth', 1118, 1195),
                ('delivery_status', 1195, 1315),
                ('remarks', 1315, 1445),
                ('authorization', 1445, 2400),
            ],
            42.0,
        ),
        (
            'Region XI',
            241, 280,
            [
                ('no', 0, 52),
                ('school_id', 52, 140),
                ('school_name', 140, 318),
                ('municipality', 318, 485),
                ('division', 485, 595),
                ('received_by', 595, 705),
                ('date_received', 705, 808),
                ('received_position', 808, 902),
                ('received_contact', 902, 998),
                ('lot2_auth', 998, 1078),
                ('lot7_auth', 1078, 1160),
                ('lot9_auth', 1160, 1245),
                ('delivery_status', 1245, 1355),
                ('remarks', 1355, 1475),
                ('authorization', 1475, 2400),
            ],
            38.0,
        ),
        (
            'Region XII',
            281, 316,
            [
                ('no', 0, 42),
                ('school_id', 42, 115),
                ('school_name', 115, 310),
                ('municipality', 310, 485),
                ('division', 485, 620),
                ('received_by', 620, 775),
                ('date_received', 775, 920),
                ('received_position', 920, 1055),
                ('received_contact', 1055, 1180),
                ('lot2_auth', 1180, 1275),
                ('lot9_auth', 1275, 1365),
                ('lot11_auth', 1365, 1448),
                ('delivery_status', 1448, 1545),
                ('remarks', 1545, 1645),
                ('authorization', 1645, 2400),
            ],
            38.0,
        ),
        (
            'CARAGA Region',
            317, 350,
            [
                ('no', 0, 42),
                ('school_id', 42, 120),
                ('school_name', 120, 300),
                ('municipality', 300, 475),
                ('division', 475, 600),
                ('received_by', 600, 720),
                ('date_received', 720, 845),
                ('received_position', 845, 945),
                ('received_contact', 945, 1075),
                ('lot2_auth', 1075, 1185),
                ('lot7_auth', 1185, 1295),
                ('lot9_auth', 1295, 1390),
                ('delivery_status', 1390, 1495),
                ('remarks', 1495, 1605),
                ('authorization', 1605, 2400),
            ],
            38.0,
        ),
    ]

    all_records = {}
    summary = {}

    for region_name, p_start, p_end, col_specs, header_y_max in sheets:
        # Collect all text items across all pages of this region sheet
        items = []
        for pno in range(p_start, p_end + 1):
            for x, y, t in page_items(pno):
                if y <= header_y_max:
                    continue
                items.append((x, y, t))

        # Step 1: Identify anchor rows from school_id column (6-digit numeric DepEd School IDs)
        sid_min, sid_max = next((a, b) for name, a, b in col_specs if name == 'school_id')
        anchors = []
        for x, y, t in items:
            if sid_min <= x < sid_max and re.fullmatch(r'\d{5,7}', t):
                anchors.append((y, t))
        anchors.sort(key=lambda pair: pair[0])

        # Compute vertical band [y_low, y_high) for each anchor row
        bands = []
        for idx, (ay, sid) in enumerate(anchors):
            prev_y = anchors[idx - 1][0] if idx > 0 else ay - 22.0
            next_y = anchors[idx + 1][0] if idx + 1 < len(anchors) else ay + 22.0
            y_low = (prev_y + ay) / 2.0
            y_high = (ay + next_y) / 2.0
            bands.append((y_low, y_high, ay, sid))

        # Helper to map an item's y into its nearest band via binary search
        import bisect
        anchor_ys = [b[2] for b in bands]

        row_cells = [defaultdict(list) for _ in bands]
        for x, y, t in items:
            if not bands:
                continue
            pos = bisect.bisect_left(anchor_ys, y)
            best_idx = None
            best_dist = 1e9
            for cand in (pos - 1, pos):
                if 0 <= cand < len(bands):
                    y_low, y_high, ay, _ = bands[cand]
                    if y_low <= y <= y_high:
                        d = abs(y - ay)
                        if d < best_dist:
                            best_dist = d
                            best_idx = cand
            if best_idx is None or best_dist > 35.0:
                continue

            col_name = None
            for cname, xmin, xmax in col_specs:
                if xmin <= x < xmax:
                    col_name = cname
                    break
            if col_name:
                row_cells[best_idx][col_name].append((y, x, t))

        done_cnt = 0
        pend_cnt = 0
        auth_cnt = 0
        for idx, (_, _, _, sid) in enumerate(bands):
            cells = row_cells[idx]

            def join_col(cname):
                vals = sorted(cells.get(cname, []), key=lambda z: (round(z[0], 1), z[1]))
                return clean_text(' '.join(v[2] for v in vals))

            raw_status = join_col('delivery_status')
            if re.search(r'\bdone\b', raw_status, re.I):
                norm_status = 'Done'
                done_cnt += 1
            elif re.search(r'transit', raw_status, re.I):
                norm_status = 'In-Transit'
                pend_cnt += 1
            else:
                norm_status = 'Pending'
                pend_cnt += 1

            remarks = join_col('remarks')
            if not remarks or remarks == '`':
                remarks = 'Delivered' if norm_status == 'Done' else 'Not yet delivered'

            auth_val = join_col('authorization')
            if auth_val == '`':
                auth_val = ''
            if auth_val:
                auth_cnt += 1

            rec = {
                'school_id': sid,
                'region': region_name,
                'school_name': join_col('school_name'),
                'municipality': join_col('municipality'),
                'division': join_col('division'),
                'received_by': join_col('received_by'),
                'date_received': join_col('date_received'),
                'received_position': join_col('received_position'),
                'received_contact': join_col('received_contact'),
                'lot2_auth': join_col('lot2_auth'),
                'lot7_auth': join_col('lot7_auth'),
                'lot9_auth': join_col('lot9_auth'),
                'lot11_auth': join_col('lot11_auth'),
                'delivery_status': norm_status,
                'remarks': remarks,
                'authorization': auth_val,
            }
            all_records[sid] = rec

        summary[region_name] = {
            'total': len(bands),
            'done': done_cnt,
            'pending': pend_cnt,
            'with_authorization': auth_cnt,
        }

    os.makedirs(os.path.dirname(OUT_PATH), exist_ok=True)
    with open(OUT_PATH, 'w', encoding='utf-8') as f:
        json.dump({'summary': summary, 'records': all_records}, f, ensure_ascii=False)

    print('=== updatedSME.pdf EXTRACTION SUMMARY ===')
    tot_all = done_all = pend_all = auth_all = 0
    for r, st in summary.items():
        tot_all += st['total']; done_all += st['done']; pend_all += st['pending']; auth_all += st['with_authorization']
        pct = (st['done'] / st['total'] * 100) if st['total'] else 0
        print(f"  {r:15s}: total={st['total']:4d}  done={st['done']:4d}  pending={st['pending']:4d}  ({pct:5.1f}%)  auth_notes={st['with_authorization']:4d}")
    print(f"  {'OVERALL':15s}: total={tot_all:4d}  done={done_all:4d}  pending={pend_all:4d}  ({done_all/tot_all*100:5.1f}%)  auth_notes={auth_all:4d}")
    print(f'Saved {len(all_records)} records to {OUT_PATH}')

    # Print a few sample records with authorization notes
    samples = [r for r in all_records.values() if r['authorization']][:8]
    print('\nSample records with Authorization:')
    for s in samples:
        print(f"  [{s['region']}] {s['school_id']} {s['school_name']} | status={s['delivery_status']} | remarks={s['remarks']} | auth={s['authorization']}")


if __name__ == '__main__':
    extract_all()
