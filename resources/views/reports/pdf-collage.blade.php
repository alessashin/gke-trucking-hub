<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $schoolName ?? 'DEPED 2-PAGE COLLAGE' }} (ID: {{ $schoolId ?? '130774' }}) - Printable Collage</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm;
        }
        * {
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            box-sizing: border-box;
        }
        .collage-sheet {
            width: 210mm;
            min-height: 277mm;
            margin: 0 auto 24px auto;
            background: #ffffff;
            padding: 12mm 12mm 10mm 12mm;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .collage-header {
            text-align: center;
            text-transform: uppercase;
            font-weight: 900;
            color: #000000;
            line-height: 1.35;
            margin-bottom: 14px;
            padding-bottom: 10px;
            border-bottom: 2px solid #0f172a;
        }
        .collage-header .line-1 { font-size: 18px; letter-spacing: 0.03em; }
        .collage-header .line-2 { font-size: 13.5px; margin-top: 2px; }
        .collage-header .line-3 { font-size: 13.5px; }
        .collage-header .line-4 { font-size: 13px; }
        .collage-header .line-5 { font-size: 13.5px; }

        .delivery-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
            flex: 1;
            align-content: start;
        }
        .delivery-photo-cell {
            border: 1.5px solid #cbd5e1;
            background: #0f172a;
            overflow: hidden;
            aspect-ratio: 4 / 3;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .delivery-photo-cell img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .id-photo-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 14px;
            flex: 1;
            align-content: start;
        }
        .id-photo-cell {
            border: 1.5px solid #cbd5e1;
            background: #f8fafc;
            overflow: hidden;
            aspect-ratio: 3 / 2;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .id-photo-cell.span-center {
            grid-column: 1 / -1;
            width: 62%;
            margin: 0 auto;
        }
        .id-photo-cell img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            background: #f8fafc;
            display: block;
        }

        @media print {
            html, body {
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
            }
            .no-print {
                display: none !important;
            }
            .collage-sheet {
                width: 100% !important;
                height: 277mm !important;
                min-height: 277mm !important;
                max-height: 277mm !important;
                margin: 0 !important;
                padding: 4mm 6mm !important;
                box-shadow: none !important;
                border: none !important;
                border-radius: 0 !important;
                overflow: hidden !important;
            }
            .page-break {
                page-break-after: always !important;
                break-after: page !important;
            }
        }
    </style>
</head>
<body class="bg-slate-200 font-sans py-6 text-slate-900">

    <!-- Top Action Toolbar (Hidden in Print / Ctrl+P) -->
    <div class="no-print max-w-[210mm] mx-auto mb-5 bg-white p-4 rounded-xl shadow-md border border-slate-300 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <a href="/pod-audit" class="flex items-center gap-1.5 px-3 py-1.5 bg-slate-100 hover:bg-slate-200 border border-slate-300 rounded-lg text-xs font-bold text-slate-700 transition">
                <i data-lucide="arrow-left" class="w-4 h-4"></i>
                <span>Back to POD Audit</span>
            </a>
            <form onsubmit="event.preventDefault(); const v = document.getElementById('jumpSchool').value.trim(); if (v) window.location.href = '/reports/pdf-collage/' + encodeURIComponent(v);" class="flex items-center gap-1.5">
                <input id="jumpSchool" type="text" placeholder="Jump School ID (e.g. 130774)"
                       class="px-2.5 py-1.5 text-xs bg-slate-50 border border-slate-300 rounded-lg w-44 font-mono">
                <button type="submit" class="px-2.5 py-1.5 bg-slate-800 text-white rounded-lg text-xs font-bold hover:bg-slate-900">Load</button>
            </form>
        </div>

        <div class="flex items-center gap-2">
            <span class="text-[11px] font-black text-indigo-800 bg-indigo-50 border border-indigo-200 px-2.5 py-1 rounded-lg uppercase">
                {{ $projectCode ?? 'SME2' }} &bull; {{ $projectName ?? 'SME 2 - SCIENCE & MATH EQUIPMENT' }}
            </span>
            <button onclick="window.print()" class="flex items-center gap-1.5 px-4 py-2 bg-blue-800 hover:bg-blue-900 text-white rounded-lg text-xs font-bold shadow-md transition">
                <i data-lucide="printer" class="w-4 h-4"></i>
                <span>Print / Save 2-Page PDF (Ctrl+P)</span>
            </button>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- PAGE 1: CENTERED 5-LINE HEADER + 2x2 WATERMARKED DELIVERY PHOTOS          -->
    <!-- ========================================================================= -->
    <section class="collage-sheet shadow-xl rounded-lg border border-slate-300 page-break">
        <div>
            <!-- Exact 5-Line Bold Centered Uppercase Header Block -->
            <header class="collage-header">
                <div class="line-1">{{ $line1 ?? 'NEW BUENAVISTA ELEMENTARY SCHOOL' }}</div>
                <div class="line-2">{{ $line2 ?? 'SCHOOL ID: 130774' }}</div>
                <div class="line-3">{{ $line3 ?? 'REGION: REGION XII (SURALLAH, SOUTH COTABATO)' }}</div>
                <div class="line-4">{{ $line4 ?? 'CONTRACT NO.: 2025-BLR4(001)-BVI-CB002-C171, C173 & C174' }}</div>
                <div class="line-5">{{ $line5 ?? 'LOT NO. 2, 9 & 11' }}</div>
            </header>

            <!-- 2x2 Grid of 4 Watermarked Delivery & Wet-Ink Signing Photos -->
            <div class="delivery-grid">
                {{ $deliveryPhotosHtml ?? '' }}
            </div>
        </div>

        <footer class="pt-3 mt-4 border-t border-slate-200 flex items-center justify-between text-[10px] font-mono text-slate-500">
            <span>GKE TRUCKING SERVICES &bull; {{ $projectName ?? 'DEPED FULFILLMENT COLLAGE' }}</span>
            <span>PAGE 1 OF 2 &bull; DELIVERY &amp; WET-INK SIGNING VERIFICATION</span>
        </footer>
    </section>

    <!-- ========================================================================= -->
    <!-- PAGE 2: REPEATED 5-LINE HEADER + SIGNATORY / INSPECTOR PHYSICAL ID PHOTOS -->
    <!-- ========================================================================= -->
    <section class="collage-sheet shadow-xl rounded-lg border border-slate-300">
        <div>
            <!-- Exact Repeated 5-Line Bold Centered Uppercase Header Block -->
            <header class="collage-header">
                <div class="line-1">{{ $line1 ?? 'NEW BUENAVISTA ELEMENTARY SCHOOL' }}</div>
                <div class="line-2">{{ $line2 ?? 'SCHOOL ID: 130774' }}</div>
                <div class="line-3">{{ $line3 ?? 'REGION: REGION XII (SURALLAH, SOUTH COTABATO)' }}</div>
                <div class="line-4">{{ $line4 ?? 'CONTRACT NO.: 2025-BLR4(001)-BVI-CB002-C171, C173 & C174' }}</div>
                <div class="line-5">{{ $line5 ?? 'LOT NO. 2, 9 & 11' }}</div>
            </header>

            <!-- Clean Printable Photo Grid of Actual Uploaded Signatory/Inspector Physical IDs -->
            <div class="id-photo-grid">
                {{ $signatoryIdPhotosHtml ?? '' }}
            </div>
        </div>

        <div>
            <!-- Synced Receiver Verification Strip (Matches Mam Steph's Excel Export Columns) -->
            <div class="mt-3 px-3 py-2 bg-slate-50 border border-slate-300 rounded text-[10px] grid grid-cols-4 gap-2 text-slate-800">
                <div><span class="block text-[8px] font-bold uppercase text-slate-400">Received By</span><strong class="uppercase">{{ $receiverName ?? 'BERLYN C. MALONES' }}</strong></div>
                <div><span class="block text-[8px] font-bold uppercase text-slate-400">Position</span><strong class="uppercase">{{ $receiverPosition ?? 'TEACHER V / SCHOOL HEAD' }}</strong></div>
                <div><span class="block text-[8px] font-bold uppercase text-slate-400">Contact No.</span><strong class="font-mono">{{ $receiverContact ?? '0917-474-6258' }}</strong></div>
                <div><span class="block text-[8px] font-bold uppercase text-slate-400">Date Received</span><strong class="font-mono">{{ $dateReceived ?? '2026-10-27' }}</strong></div>
            </div>

            <footer class="pt-2.5 mt-2 border-t border-slate-200 flex items-center justify-between text-[10px] font-mono text-slate-500">
                <span>GKE TRUCKING SERVICES &bull; {{ $projectCode ?? 'SME2' }} &bull; SIGNATORY &amp; INSPECTOR ID PHOTOS</span>
                <span>PAGE 2 OF 2 &bull; OFFICIAL PHYSICAL IDS (PRC / UMID / DEPED ID)</span>
            </footer>
        </div>
    </section>

    <script>
        lucide.createIcons();
    </script>
</body>
</html>
