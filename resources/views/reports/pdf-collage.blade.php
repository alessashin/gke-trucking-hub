<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="/images/cleangkelogo.png">
    <title>{{ $schoolName ?? 'DEPED 2-PAGE COLLAGE' }} (ID: {{ $schoolId ?? '130774' }}) - Printable Collage</title>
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
        html, body {
            margin: 0;
            padding: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: #e2e8f0;
            color: #0f172a;
        }
        body {
            padding: 20px 12px 32px 12px;
        }

        /* Screen-only Top Action Toolbar (self-contained, zero CDN reliance) */
        .print-toolbar {
            max-width: 210mm;
            margin: 0 auto 18px auto;
            background: #ffffff;
            padding: 12px 16px;
            border-radius: 12px;
            border: 1px solid #cbd5e1;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.08);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .toolbar-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 12px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            line-height: 1.2;
        }
        .btn-muted {
            background: #f1f5f9;
            color: #334155;
            border-color: #cbd5e1;
        }
        .btn-muted:hover { background: #e2e8f0; }
        .btn-dark {
            background: #1e293b;
            color: #ffffff;
        }
        .btn-dark:hover { background: #0f172a; }
        .btn-primary {
            background: #1e40af;
            color: #ffffff;
            box-shadow: 0 2px 6px rgba(30, 64, 175, 0.25);
        }
        .btn-primary:hover { background: #1e3a8a; }
        .jump-input {
            padding: 7px 10px;
            font-size: 12px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            background: #f8fafc;
            border: 1.5px solid #cbd5e1;
            border-radius: 8px;
            width: 195px;
            color: #0f172a;
            outline: none;
            transition: border-color 0.15s ease, background-color 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
        }
        .jump-input:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
        }
        .jump-input.border-red-500 {
            border-color: #ef4444 !important;
            box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.16);
        }
        .jump-input.bg-red-50 {
            background: #fef2f2 !important;
        }
        .jump-input.text-red-900 {
            color: #7f1d1d !important;
        }
        .jump-error-banner {
            width: 100%;
            margin-top: 2px;
            padding: 8px 12px;
            border-radius: 8px;
            border: 1px solid #fca5a5;
            background: #fef2f2;
            color: #991b1b;
            font-size: 12px;
            font-weight: 700;
            display: none;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }
        .jump-error-banner.is-visible {
            display: flex;
        }
        .btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        .project-pill {
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            color: #3730a3;
            background: #eef2ff;
            border: 1px solid #c7d2fe;
            padding: 5px 10px;
            border-radius: 8px;
        }

        /* Exact A4 Printable Sheet (273mm safe height leaves 4mm Chrome/Edge rounding buffer) */
        .collage-sheet {
            width: 210mm;
            height: 273mm;
            max-height: 273mm;
            margin: 0 auto 22px auto;
            background: #ffffff;
            padding: 8mm 10mm 7mm 10mm;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.14);
            display: flex;
            flex-direction: column;
            gap: 8px;
            overflow: hidden;
        }

        /* 5-Line Bold Centered Uppercase Header with Official GKE Logo (balanced 3-col grid keeps text perfectly centered) */
        .collage-header {
            flex: 0 0 auto;
            display: grid;
            grid-template-columns: 60px minmax(0, 1fr) 60px;
            align-items: center;
            gap: 10px;
            padding-bottom: 7px;
            border-bottom: 2px solid #0f172a;
        }
        .collage-header-logo {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            border: 2px solid #0e265c;
            background: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            padding: 0;
        }
        .collage-header-logo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
            display: block;
        }
        .collage-header-logo-fallback {
            display: none;
            width: 100%;
            height: 100%;
            border-radius: 50%;
            background: #0e265c;
            color: #ffffff;
            font-size: 13px;
            font-weight: 900;
            align-items: center;
            justify-content: center;
            letter-spacing: 0.04em;
        }
        .collage-header-text {
            text-align: center;
            text-transform: uppercase;
            font-weight: 900;
            color: #000000;
            line-height: 1.24;
            overflow-wrap: anywhere;
            word-break: break-word;
        }
        .collage-header .line-1 { font-size: 15.5px; letter-spacing: 0.02em; }
        .collage-header .line-2 { font-size: 12px; margin-top: 2px; }
        .collage-header .line-3 { font-size: 12px; }
        .collage-header .line-4 { font-size: 11.5px; }
        .collage-header .line-5 { font-size: 12px; }

        /* Flex-Constrained Photo Region (never expands beyond sheet height!) */
        .collage-body {
            flex: 1 1 0%;
            min-height: 0;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        .delivery-grid {
            flex: 1 1 0%;
            min-height: 0;
            height: 100%;
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            grid-template-rows: repeat(2, minmax(0, 1fr));
            gap: 8px;
        }
        .delivery-photo-cell {
            width: 100%;
            height: 100%;
            min-height: 0;
            border: 1.5px solid #cbd5e1;
            background: #0f172a;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        /* object-fit: contain guarantees portrait delivery photos NEVER crop top GKE emblem or bottom GPS watermark */
        .delivery-photo-cell img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
            background: #0f172a;
        }

        .id-photo-grid {
            flex: 1 1 0%;
            min-height: 0;
            height: 100%;
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            grid-template-rows: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }
        .id-photo-cell {
            width: 100%;
            height: 100%;
            min-height: 0;
            border: 1.5px solid #cbd5e1;
            background: #f8fafc;
            overflow: hidden;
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

        /* Self-Contained Footer (zero Tailwind CDN dependency) */
        .collage-bottom {
            flex: 0 0 auto;
        }
        .collage-footer {
            padding-top: 6px;
            margin-top: 6px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-size: 9.5px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            color: #64748b;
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
                height: 273mm !important;
                max-height: 273mm !important;
                min-height: 0 !important;
                margin: 0 !important;
                padding: 3mm 4mm 3mm 4mm !important;
                box-shadow: none !important;
                border: none !important;
                border-radius: 0 !important;
                overflow: hidden !important;
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }
            .page-break {
                page-break-after: always !important;
                break-after: page !important;
            }
            .last-page {
                page-break-after: auto !important;
                break-after: auto !important;
            }
        }
    </style>
</head>
<body>

    <!-- Top Action Toolbar (Hidden in Print / Ctrl+P) -->
    <div class="no-print print-toolbar">
        <div class="toolbar-group">
            <a href="/pod-audit" class="btn btn-muted">
                <span>&larr;</span>
                <span>Back to POD Audit</span>
            </a>
            <form id="jumpSchoolForm" class="toolbar-group" novalidate>
                <input id="jumpSchool" type="text" placeholder="Jump School ID (e.g. 130774)" class="jump-input" autocomplete="off">
                <button id="jumpSchoolBtn" type="submit" class="btn btn-dark">Load</button>
            </form>
        </div>

        <div class="toolbar-group">
            <span id="activeContractPill" class="project-pill" data-project-code="{{ $projectCode ?? 'SME2' }}">
                {{ $projectCode ?? 'SME2' }} &bull; {{ $projectName ?? 'SME 2 - SCIENCE & MATH EQUIPMENT' }}
            </span>
            <button onclick="window.print()" class="btn btn-primary">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                <span>Print / Save 2-Page PDF (Ctrl+P)</span>
            </button>
        </div>

        <!-- Inline Red Validation Warning (shown when entered School ID is not found in active contract) -->
        <div id="jumpSchoolError" class="jump-error-banner" role="alert" aria-live="polite">
            <span id="jumpSchoolErrorText"></span>
            <button type="button" id="jumpSchoolErrorClose"
                    style="background:transparent;border:none;color:#991b1b;font-weight:900;font-size:15px;line-height:1;cursor:pointer;padding:0 2px;"
                    title="Dismiss">&times;</button>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- PAGE 1: CENTERED 5-LINE HEADER + 2x2 WATERMARKED DELIVERY PHOTOS          -->
    <!-- ========================================================================= -->
    <section class="collage-sheet page-break">
        <header class="collage-header">
            <div class="collage-header-logo">
                <img src="{{ $logoDataUri ?? '/images/cleangkelogo.png' }}" alt="GKE Trucking Services Logo"
                     onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                <span class="collage-header-logo-fallback">GKE</span>
            </div>
            <div class="collage-header-text">
                <div class="line-1">{{ $line1 ?? 'NEW BUENAVISTA ELEMENTARY SCHOOL' }}</div>
                <div class="line-2">{{ $line2 ?? 'SCHOOL ID: 130774' }}</div>
                <div class="line-3">{{ $line3 ?? 'REGION: REGION XII (SURALLAH, SOUTH COTABATO)' }}</div>
                <div class="line-4">{{ $line4 ?? 'CONTRACT NO.: 2025-BLR4(001)-BVI-CB002-C171, C173 & C174' }}</div>
                <div class="line-5">{{ $line5 ?? 'LOT NO. 2, 9 & 11' }}</div>
            </div>
            <div></div>
        </header>

        <div class="collage-body">
            <div class="delivery-grid">
                {{ $deliveryPhotosHtml ?? '' }}
            </div>
        </div>

        <footer class="collage-bottom collage-footer">
            <span>GKE TRUCKING SERVICES &bull; {{ $projectName ?? 'DEPED FULFILLMENT COLLAGE' }}</span>
            <span>PAGE 1 OF 2 &bull; DELIVERY &amp; WET-INK SIGNING VERIFICATION</span>
        </footer>
    </section>

    <!-- ========================================================================= -->
    <!-- PAGE 2: REPEATED 5-LINE HEADER + SIGNATORY / INSPECTOR PHYSICAL ID PHOTOS -->
    <!-- ========================================================================= -->
    <section class="collage-sheet last-page">
        <header class="collage-header">
            <div class="collage-header-logo">
                <img src="{{ $logoDataUri ?? '/images/cleangkelogo.png' }}" alt="GKE Trucking Services Logo"
                     onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                <span class="collage-header-logo-fallback">GKE</span>
            </div>
            <div class="collage-header-text">
                <div class="line-1">{{ $line1 ?? 'NEW BUENAVISTA ELEMENTARY SCHOOL' }}</div>
                <div class="line-2">{{ $line2 ?? 'SCHOOL ID: 130774' }}</div>
                <div class="line-3">{{ $line3 ?? 'REGION: REGION XII (SURALLAH, SOUTH COTABATO)' }}</div>
                <div class="line-4">{{ $line4 ?? 'CONTRACT NO.: 2025-BLR4(001)-BVI-CB002-C171, C173 & C174' }}</div>
                <div class="line-5">{{ $line5 ?? 'LOT NO. 2, 9 & 11' }}</div>
            </div>
            <div></div>
        </header>

        <div class="collage-body">
            <div class="id-photo-grid">
                {{ $signatoryIdPhotosHtml ?? '' }}
            </div>
        </div>

        <footer class="collage-bottom collage-footer">
            <span>GKE TRUCKING SERVICES &bull; {{ $projectCode ?? 'SME2' }} &bull; SIGNATORY &amp; INSPECTOR ID PHOTOS</span>
            <span>PAGE 2 OF 2 &bull; OFFICIAL PHYSICAL IDS (PRC / UMID / DEPED ID)</span>
        </footer>
    </section>

    <script>
        (function () {
            const form = document.getElementById('jumpSchoolForm');
            const input = document.getElementById('jumpSchool');
            const loadBtn = document.getElementById('jumpSchoolBtn');
            const errBox = document.getElementById('jumpSchoolError');
            const errText = document.getElementById('jumpSchoolErrorText');
            const errClose = document.getElementById('jumpSchoolErrorClose');
            const projectPill = document.getElementById('activeContractPill');
            if (!form || !input || !loadBtn || !errBox || !errText) return;

            const fallbackContractCode = (projectPill?.getAttribute('data-project-code') || 'ACTIVE CONTRACT').trim();
            let checking = false;

            function clearJumpError() {
                input.classList.remove('border-red-500', 'bg-red-50', 'text-red-900');
                input.removeAttribute('aria-invalid');
                errText.textContent = '';
                errBox.classList.remove('is-visible');
            }

            function showJumpError(msg) {
                input.classList.add('border-red-500', 'bg-red-50', 'text-red-900');
                input.setAttribute('aria-invalid', 'true');
                errText.textContent = msg;
                errBox.classList.add('is-visible');
            }

            // Clear red error state immediately as soon as the user edits the input
            input.addEventListener('input', clearJumpError);
            if (errClose) errClose.addEventListener('click', clearJumpError);

            async function handleJumpSubmit(event) {
                if (event) event.preventDefault();
                if (checking) return;

                const entered = input.value.trim();
                if (!entered) {
                    showJumpError(`⚠ Please enter a 6-digit School ID in ${fallbackContractCode}.`);
                    input.focus();
                    return;
                }

                checking = true;
                loadBtn.disabled = true;
                loadBtn.textContent = 'Checking...';
                try {
                    const res = await fetch('/api/v1/schools/check-id?school_id=' + encodeURIComponent(entered), {
                        credentials: 'same-origin'
                    });
                    if (res.status === 401 || res.status === 403) {
                        showJumpError('⚠ Session expired — please sign in again to validate and load this School ID.');
                        return;
                    }
                    if (!res.ok) {
                        showJumpError(`⚠ Unable to verify School ID ${entered} right now. Please try again.`);
                        return;
                    }
                    const data = await res.json();
                    const activeCode = (data.project_code || fallbackContractCode || 'Active Contract').trim();
                    if (data.exists && data.school && data.school.school_id) {
                        clearJumpError();
                        window.location.href = '/reports/pdf-collage/' + encodeURIComponent(data.school.school_id);
                        return;
                    }
                    // Invalid or missing in active contract: stay on current collage page and highlight red inline
                    showJumpError(`⚠ School ID ${entered} is not found in ${activeCode}.`);
                    input.focus();
                } catch (_) {
                    showJumpError(`⚠ Network error while checking School ID ${entered}. Please check your connection.`);
                } finally {
                    checking = false;
                    loadBtn.disabled = false;
                    loadBtn.textContent = 'Load';
                }
            }

            form.addEventListener('submit', handleJumpSubmit);
        })();
    </script>

</body>
</html>
