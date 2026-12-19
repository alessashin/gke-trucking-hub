@extends('layouts.admin')

@section('title', 'Multi-Region Analytics Dashboard')
@section('page_title', 'Multi-Region & Division Fulfillment Analytics')

@section('content')
<div class="space-y-6" x-data="dashboardAnalytics()" x-init="init()">

    <!-- 1. HERO BANNER + EXCEL IMPORT / EXPORT TOOLBAR -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 p-6 bg-gradient-to-r from-royal-950 via-royal-900 to-blue-700 text-white rounded-2xl shadow-lg border border-blue-900/50">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-emerald-500/25 text-emerald-200 border border-emerald-400/40"
                      x-text="'● ' + (activeProject?.code || 'SME2') + ' Workspace'"></span>
                <span class="text-xs text-blue-200 font-semibold"
                      x-text="(summary.nationwideTotal || 0).toLocaleString() + ' Schools • ' + (summary.regionCount || regionalCards.length || 0) + ' Detected Regions'"></span>
            </div>
            <h1 class="text-2xl font-black tracking-tight mt-1" x-text="activeProject?.name || 'SME 2 - Science & Math Equipment'"></h1>
            <p class="mt-0.5 text-xs text-blue-100/90 font-medium">
                <span x-text="activeProject?.client_name || 'Department of Education (DepEd)'"></span>
                <template x-if="activeProject?.contract_no">
                    <span> &bull; Contract: <span class="font-mono font-bold text-white" x-text="activeProject.contract_no"></span></span>
                </template>
                <template x-if="activeProject?.cargo_type">
                    <span> &bull; <span class="text-amber-300 font-bold" x-text="activeProject.cargo_type"></span></span>
                </template>
            </p>
            <!-- DepEd Quotation, Transaction & Target Completion Dates -->
            <div class="mt-2.5 flex flex-wrap items-center gap-2 text-[11px]">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white/10 border border-white/20 text-blue-100">
                    <i data-lucide="file-text" class="w-3 h-3 text-sky-300"></i>
                    <span class="text-blue-200/80">Quotation:</span>
                    <strong class="font-mono text-white" x-text="formatDateDisplay(activeProject?.quotation_date)"></strong>
                </span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white/10 border border-white/20 text-blue-100">
                    <i data-lucide="calendar-check" class="w-3 h-3 text-emerald-300"></i>
                    <span class="text-blue-200/80">Transaction:</span>
                    <strong class="font-mono text-white" x-text="formatDateDisplay(activeProject?.transaction_date)"></strong>
                </span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white/10 border border-white/20 text-blue-100">
                    <i data-lucide="flag" class="w-3 h-3 text-amber-300"></i>
                    <span class="text-blue-200/80">Target Completion:</span>
                    <strong class="font-mono text-white" x-text="formatDateDisplay(activeProject?.target_completion_date)"></strong>
                </span>
                <button type="button"
                        x-show="canEditContractDates"
                        @click="openContractDatesModal()"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-amber-400/20 hover:bg-amber-400/35 border border-amber-300/40 text-amber-100 font-bold transition"
                        title="Edit DepEd Quotation, Transaction & Target Completion Dates">
                    <i data-lucide="calendar-cog" class="w-3 h-3"></i>
                    <span>Edit Dates</span>
                </button>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <!-- Upload Excel (.xlsx) -->
            <label class="cursor-pointer flex items-center gap-2 px-3.5 py-2 bg-white/15 hover:bg-white/25 border border-white/25 rounded-xl text-xs font-bold transition shadow-sm">
                <i data-lucide="upload" class="w-4 h-4 text-sky-200"></i>
                <span x-text="uploadingExcel ? 'Importing Excel...' : 'Upload Excel (.xlsx)'"></span>
                <input type="file" accept=".xlsx,.xls" class="hidden" @change="uploadExcel($event)" :disabled="uploadingExcel">
            </label>

            <!-- Export Updated Status (.xlsx) -->
            <a :href="'/api/v1/excel/export' + (selectedRegion !== 'All Regions' ? '?region=' + encodeURIComponent(selectedRegion) : '')"
               class="flex items-center gap-2 px-3.5 py-2 bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl text-xs font-bold transition shadow-md">
                <i data-lucide="file-spreadsheet" class="w-4 h-4"></i>
                <span>Export Updated Status (.xlsx)</span>
            </a>

            <a href="/routes" class="flex items-center gap-2 px-3.5 py-2 bg-royal-500 hover:bg-royal-600 rounded-xl text-xs font-bold transition shadow-md">
                <i data-lucide="route" class="w-4 h-4"></i>
                <span>Route Planner</span>
            </a>
        </div>
    </div>

    <!-- 2. IMPORTANT / PRIORITY MESSAGES (Always visible at top regardless of region filter) -->
    <div class="bg-white rounded-2xl border shadow-xs overflow-hidden"
         :class="(priorityUnreadCount > 0 || activeDelays.length > 0) ? 'border-rose-300' : 'border-slate-200/90'">
        <div class="px-5 py-3 border-b flex flex-wrap items-center justify-between gap-2"
             :class="(priorityUnreadCount > 0 || activeDelays.length > 0)
                 ? 'bg-gradient-to-r from-rose-50 via-amber-50/80 to-white border-rose-200'
                 : 'bg-slate-50/80 border-slate-100'">
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider flex items-center gap-1"
                      :class="(priorityUnreadCount > 0 || activeDelays.length > 0) ? 'bg-rose-600 text-white' : 'bg-emerald-100 text-emerald-800'">
                    <i data-lucide="alert-triangle" class="w-3 h-3"></i>
                    <span>Important / Priority Messages</span>
                </span>
                <span x-show="priorityUnreadCount > 0" x-cloak
                      class="px-2 py-0.5 rounded-full bg-rose-100 border border-rose-300 text-rose-800 text-[10px] font-black"
                      x-text="priorityUnreadCount + ' Unread'"></span>
                <span class="text-[11px] font-semibold text-slate-500">
                    All Regions &bull; Delay reports, SOS/roadblocks &amp; flagged deliveries
                </span>
            </div>
            <div class="flex items-center gap-3 text-[11px] font-bold">
                <a href="/messages" class="text-royal-700 hover:underline">Open Messages &rarr;</a>
                <a href="/shipments?tab=Delayed" class="text-rose-700 hover:underline">Delayed Shipments &rarr;</a>
            </div>
        </div>

        <div x-show="priorityMessages.length === 0 && activeDelays.length === 0" class="px-5 py-3 text-xs text-slate-500 flex items-center gap-2">
            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
            <span>All clear &mdash; No urgent messages, roadblocks, or active delay alerts right now.</span>
        </div>

        <div x-show="priorityMessages.length > 0" x-cloak class="divide-y divide-slate-100 max-h-72 overflow-y-auto">
            <template x-for="pm in priorityMessages.slice(0, 8)" :key="pm.id">
                <div class="px-5 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 text-xs hover:bg-rose-50/40 transition"
                     :class="pm.is_unread ? 'bg-rose-50/25' : ''">
                    <div class="min-w-0 space-y-1 flex-1">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span x-show="pm.is_unread" class="w-2 h-2 rounded-full bg-rose-600 flex-shrink-0" title="Unread priority message"></span>
                            <span class="px-2 py-0.5 rounded-md border font-black text-[10px]"
                                  :class="pm.priority_severity === 'critical' ? 'bg-rose-100 border-rose-300 text-rose-900' : 'bg-amber-100 border-amber-300 text-amber-950'"
                                  x-text="(pm.priority_icon || '⚠️') + ' ' + pm.priority_tag"></span>
                            <span x-show="pm.resolution_status"
                                  class="px-2 py-0.5 rounded-full text-[10px] font-black border"
                                  :class="resolutionStatusClass(pm.resolution_status)"
                                  x-text="pm.resolution_status"></span>
                            <span x-show="pm.region && pm.region !== 'All Regions'"
                                  class="px-1.5 py-0.5 rounded bg-royal-50 text-royal-800 font-bold text-[10px]"
                                  x-text="pm.region"></span>
                            <span class="font-bold text-slate-900" x-text="pm.sender_name || 'Operations'"></span>
                            <span class="text-[10px] text-slate-400" x-text="'in ' + (pm.channel_name || 'Messages')"></span>
                        </div>
                        <p class="text-[11px] text-slate-700 line-clamp-2" :class="pm.is_unread ? 'font-bold' : ''" x-text="pm.message"></p>
                        <div x-show="pm.backup_driver_name || pm.resolution_note" class="flex flex-wrap items-center gap-2 text-[10px] pt-0.5">
                            <span x-show="pm.backup_driver_name"
                                  class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-sky-50 border border-sky-200 text-sky-900 font-bold">
                                <i data-lucide="user-check" class="w-3 h-3"></i>
                                <span x-text="'Backup: ' + pm.backup_driver_name + (pm.backup_driver_plate ? ' (' + pm.backup_driver_plate + ')' : '')"></span>
                            </span>
                            <span x-show="pm.resolution_note" class="text-slate-500 italic truncate max-w-md" x-text="pm.resolution_note"></span>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 text-[10px] text-slate-500 flex-shrink-0">
                        <span class="font-mono mr-1" x-text="(pm.created_at || '').slice(0, 16).replace('T', ' ')"></span>
                        <button type="button"
                                x-show="pm.delay_id && pm.resolution_status !== 'Resolved' && canResolveIncidents"
                                @click="openBackupResolutionModal(pm)"
                                class="px-2.5 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-black shadow-2xs flex items-center gap-1 transition">
                            <i data-lucide="shield-plus" class="w-3 h-3"></i>
                            <span>Find Available Backup</span>
                        </button>
                        <a :href="pm.link || '/messages'"
                           class="px-2.5 py-1.5 rounded-lg bg-royal-50 hover:bg-royal-100 text-royal-700 font-bold transition">View &rarr;</a>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <!-- EMPTY WORKSPACE ONBOARDING CARD (brand-new contract before first Excel upload) -->
    <div x-show="loaded && ((summary.nationwideTotal || 0) === 0 || regionalCards.length === 0)" x-cloak
         class="bg-white rounded-2xl border-2 border-dashed border-royal-300 p-8 text-center space-y-3 shadow-xs">
        <div class="w-12 h-12 mx-auto rounded-2xl bg-royal-50 text-royal-700 flex items-center justify-center">
            <i data-lucide="file-spreadsheet" class="w-6 h-6"></i>
        </div>
        <h2 class="text-base font-black text-slate-900">No regions loaded yet</h2>
        <p class="text-xs text-slate-500 max-w-lg mx-auto">
            No regions loaded yet &mdash; Upload this contract's Excel file (<code class="font-mono text-royal-700">.xlsx</code>) to populate its regions and schools for <strong x-text="activeProject?.name || 'this contract'"></strong>. All worksheets, regions, divisions, lots, and statuses are detected automatically.
        </p>
        <div class="pt-1">
            <label class="cursor-pointer inline-flex items-center gap-2 px-5 py-2.5 bg-royal-700 hover:bg-royal-800 text-white rounded-xl text-xs font-bold shadow-md transition">
                <i data-lucide="upload" class="w-4 h-4"></i>
                <span x-text="uploadingExcel ? 'Importing Masterlist...' : ('Upload Master Excel (.xlsx) for ' + (activeProject?.code || 'Project'))"></span>
                <input type="file" accept=".xlsx,.xls" class="hidden" @change="uploadExcel($event)" :disabled="uploadingExcel">
            </label>
        </div>
    </div>

    <!-- 3. TOP SUMMARY KPI STRIP FOR SELECTED REGION -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Deliveries</span>
                <div class="p-1.5 bg-blue-50 text-blue-600 rounded-lg"><i data-lucide="school" class="w-4 h-4"></i></div>
            </div>
            <div class="text-2xl font-black text-slate-900" x-text="(activeTotals.total || 0).toLocaleString()">0</div>
            <div class="text-[11px] text-blue-600 font-semibold mt-1" x-text="selectedRegion"></div>
        </div>

        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-600">Completed (Done)</span>
                <div class="p-1.5 bg-emerald-50 text-emerald-600 rounded-lg"><i data-lucide="check-circle-2" class="w-4 h-4"></i></div>
            </div>
            <div class="text-2xl font-black text-emerald-700" x-text="(activeTotals.done || 0).toLocaleString()">0</div>
            <div class="text-[11px] text-emerald-600 font-bold mt-1" x-text="(activeTotals.pct || 0).toFixed(2) + '% Completion'"></div>
        </div>

        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[11px] font-bold uppercase tracking-wider text-amber-600">Pending</span>
                <div class="p-1.5 bg-amber-50 text-amber-600 rounded-lg"><i data-lucide="clock" class="w-4 h-4"></i></div>
            </div>
            <div class="text-2xl font-black text-amber-700" x-text="(activeTotals.pending || 0).toLocaleString()">0</div>
            <div class="text-[11px] text-slate-500 font-semibold mt-1">Remaining deliveries</div>
        </div>

        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-600">Total Cartons</span>
                <div class="p-1.5 bg-indigo-50 text-indigo-600 rounded-lg"><i data-lucide="boxes" class="w-4 h-4"></i></div>
            </div>
            <div class="text-2xl font-black text-indigo-900" x-text="(activeTotals.cartons || 0).toLocaleString()">0</div>
            <div class="text-[11px] text-indigo-600 font-semibold mt-1 truncate"
                 x-text="dynamicLots.length > 0 ? (dynamicLots.map(l => l.label).join(', ') + ' Combined') : (activeProject?.cargo_type || 'Project Cargo')"></div>
        </div>

        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[11px] font-bold uppercase tracking-wider text-purple-600">POD / IAR Ready</span>
                <div class="p-1.5 bg-purple-50 text-purple-600 rounded-lg"><i data-lucide="file-check-2" class="w-4 h-4"></i></div>
            </div>
            <div class="text-2xl font-black text-purple-700" x-text="(summary.podPhotoCount ?? 0).toLocaleString()">0</div>
            <div class="text-[11px] mt-1">
                <template x-if="summary.latestCollageTarget">
                    <a :href="'/reports/pdf-collage/' + encodeURIComponent(summary.latestCollageTarget)" target="_blank" class="text-royal-600 hover:underline font-bold">Open 2-Page Collage &rarr;</a>
                </template>
                <template x-if="!summary.latestCollageTarget">
                    <span class="text-slate-400 font-semibold">No schools loaded yet</span>
                </template>
            </div>
        </div>
    </div>

    <!-- 4. DYNAMIC REGIONAL COMPLETION CARDS -->
    <div x-show="regionalCards.length > 0">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <h2 class="text-sm font-black text-slate-800 uppercase tracking-wider flex items-center gap-2">
                <i data-lucide="map" class="w-4 h-4 text-royal-600"></i>
                <span>Regional Completion Cards (<span x-text="regionalCards.length"></span> Regions)</span>
            </h2>
            <div class="flex items-center gap-2">
                <button type="button"
                        x-show="selectedRegion !== 'All Regions' && !isRegionLocked" x-cloak
                        @click="selectRegion('All Regions')"
                        class="px-2.5 py-1 rounded-lg bg-royal-50 hover:bg-royal-100 text-royal-800 border border-royal-200 text-xs font-bold flex items-center gap-1.5 transition">
                    <span x-text="'Filtered: ' + selectedRegion"></span>
                    <span class="text-royal-500 font-black">&times; Show All</span>
                </button>
                <span class="text-xs text-slate-500 font-medium">Click a region card to filter its divisions</span>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            <template x-for="card in regionalCards" :key="card.region">
                <div @click="if (!isRegionLocked || card.region === lockedRegion) selectRegion((selectedRegion === card.region && !isRegionLocked) ? 'All Regions' : card.region)"
                     class="bg-white rounded-xl p-4 border-2 transition cursor-pointer hover:shadow-md"
                     :class="selectedRegion === card.region
                         ? 'border-royal-600 ring-2 ring-royal-100 shadow-sm'
                         : 'border-slate-200/90 hover:border-royal-300'">
                    <div class="flex items-center justify-between mb-2">
                        <h3 class="text-sm font-black text-slate-900" x-text="card.region"></h3>
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-black"
                              :class="card.pct > 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600'"
                              x-text="card.pct.toFixed(2) + '%'"></span>
                    </div>

                    <div class="grid grid-cols-3 gap-2 text-center my-3 bg-slate-50 rounded-lg p-2 border border-slate-100">
                        <div>
                            <div class="text-[10px] font-bold uppercase text-slate-400">Total</div>
                            <div class="text-base font-black text-slate-800" x-text="card.total.toLocaleString()"></div>
                        </div>
                        <div>
                            <div class="text-[10px] font-bold uppercase text-emerald-600">Done</div>
                            <div class="text-base font-black text-emerald-700" x-text="card.done.toLocaleString()"></div>
                        </div>
                        <div>
                            <div class="text-[10px] font-bold uppercase text-amber-600">Pending</div>
                            <div class="text-base font-black text-amber-700" x-text="card.pending.toLocaleString()"></div>
                        </div>
                    </div>

                    <div class="w-full h-2.5 bg-slate-200 rounded-full overflow-hidden">
                        <div class="h-full bg-gradient-to-r from-royal-600 to-emerald-500 rounded-full transition-all duration-500"
                             :style="'width: ' + Math.min(100, Math.max(card.pct, card.done > 0 ? 3 : 0)) + '%'"></div>
                    </div>
                    <div class="flex items-center justify-between text-[11px] text-slate-500 mt-2">
                        <span x-text="card.divisions + ' Divisions'"></span>
                        <span class="font-mono font-semibold text-royal-700" x-text="(card.cartons || 0).toLocaleString() + ' ctns'"></span>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <!-- 5. DYNAMIC LOT CARGO SUMMARY WIDGET (Per-Contract Lot Schema) -->
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-xs p-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 mb-4 border-b border-slate-100">
            <div class="flex items-center gap-2">
                <i data-lucide="package-check" class="w-5 h-5 text-royal-600"></i>
                <div>
                    <h2 class="text-sm font-black text-slate-900">
                        Lot / Package Cargo Summary (<span x-text="dynamicLots.length"></span> Contract Lot<span x-text="dynamicLots.length === 1 ? '' : 's'"></span>)
                    </h2>
                    <p class="text-[11px] text-slate-500">
                        Dynamic cargo breakdown for <strong x-text="activeProject?.name || 'Active Project'"></strong> &bull; <strong x-text="selectedRegion"></strong>
                    </p>
                </div>
            </div>
            <button x-show="(summary.checklistCount || 0) > 0" @click="openChecklistModal()"
                    class="px-3.5 py-1.5 bg-royal-50 hover:bg-royal-100 text-royal-800 border border-royal-200 rounded-lg text-xs font-bold flex items-center gap-1.5 transition">
                <i data-lucide="clipboard-list" class="w-4 h-4"></i>
                <span>Inspect Item Checklists (<span x-text="summary.checklistCount || 0"></span>)</span>
            </button>
        </div>

        <template x-if="dynamicLots.length === 0">
            <div class="p-6 rounded-xl bg-slate-50 border border-dashed border-slate-200 text-center text-xs text-slate-500">
                No lot/package columns detected yet for <strong x-text="activeProject?.name || 'this contract'"></strong>. Upload an Excel (.xlsx) masterlist with lot columns (e.g. <code class="font-mono text-royal-700">LOT 1</code>, <code class="font-mono text-royal-700">LOT 5</code>, <code class="font-mono text-royal-700">PACKAGE A</code>) to populate dynamic cargo summaries.
            </div>
        </template>

        <div x-show="dynamicLots.length > 0"
             class="grid gap-4"
             :class="dynamicLots.length === 1 ? 'grid-cols-1' : (dynamicLots.length === 2 ? 'grid-cols-1 md:grid-cols-2' : 'grid-cols-1 md:grid-cols-3')">
            <template x-for="(lot, idx) in dynamicLots" :key="lot.key">
                <div class="p-4 rounded-xl border bg-gradient-to-br flex flex-col justify-between" :class="lotCardBg(idx)">
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-2">
                            <span class="px-2.5 py-0.5 text-white rounded text-[10px] font-black uppercase flex-shrink-0"
                                  :class="lotBadgeBg(idx)"
                                  x-text="lot.label"></span>
                            <span class="text-[11px] font-bold truncate" :class="lotAccentText(idx)"
                                  x-text="(lot.schools_count || 0).toLocaleString() + ' Schools'"></span>
                        </div>
                        <h3 class="text-sm font-black text-slate-900 mb-3 leading-snug"
                            x-text="lot.description || (activeProject?.cargo_type || lot.label)"></h3>
                    </div>
                    <div class="grid grid-cols-2 gap-2 text-xs">
                        <div class="bg-white p-2.5 rounded-lg border border-slate-200/70">
                            <span class="text-[10px] font-bold text-slate-400 uppercase block">Cartons</span>
                            <span class="text-sm font-black text-slate-900" x-text="(lot.cartons || 0).toLocaleString()">0</span>
                        </div>
                        <div class="bg-white p-2.5 rounded-lg border border-slate-200/70">
                            <span class="text-[10px] font-bold text-slate-400 uppercase block">Avg / School</span>
                            <span class="text-sm font-black text-indigo-700"
                                  x-text="(lot.avg_per_school !== undefined ? Number(lot.avg_per_school).toFixed(1) : (lot.schools_count > 0 ? (lot.cartons / lot.schools_count).toFixed(1) : '0.0')) + ' ctns'">0.0 ctns</span>
                        </div>
                        <template x-if="lot.cbm > 0 || lot.gross_wt > 0">
                            <div class="bg-white p-2.5 rounded-lg border border-slate-200/70">
                                <span class="text-[10px] font-bold text-slate-400 uppercase block">Total CBM</span>
                                <span class="text-sm font-black text-blue-700" x-text="Number(lot.cbm || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' m³'">0.00 m³</span>
                            </div>
                        </template>
                        <template x-if="lot.cbm > 0 || lot.gross_wt > 0">
                            <div class="bg-white p-2.5 rounded-lg border border-slate-200/70">
                                <span class="text-[10px] font-bold text-slate-400 uppercase block">Gross WT</span>
                                <span class="text-sm font-black text-slate-800" x-text="Math.round(lot.gross_wt || 0).toLocaleString() + ' kg'">0 kg</span>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <!-- 5B. DRIVER WORKLOAD & AVAILABILITY SUMMARY (Strictly Read-Only Live Counts) -->
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="flex items-center gap-2.5">
                <div class="p-2 rounded-xl bg-royal-50 text-royal-700 border border-royal-100">
                    <i data-lucide="gauge" class="w-4 h-4"></i>
                </div>
                <div>
                    <h2 class="text-sm font-black text-slate-900">Driver Workload &amp; Availability</h2>
                    <p class="text-[11px] text-slate-500">
                        Live read-only dispatch load from active shipments &amp; school stops &bull; <strong x-text="selectedRegion"></strong>
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-1.5 text-[10px] font-black">
                <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-200"
                      x-text="'Available: ' + (driverWorkloadCounts.available || 0)"></span>
                <span class="px-2.5 py-1 rounded-full bg-blue-100 text-blue-800 border border-blue-200"
                      x-text="'Active: ' + (driverWorkloadCounts.active || 0)"></span>
                <span class="px-2.5 py-1 rounded-full bg-rose-100 text-rose-800 border border-rose-200"
                      x-text="'Heavy Load: ' + (driverWorkloadCounts.heavy_load || 0)"></span>
                <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 border border-slate-200"
                      x-text="'On Backup / Rest: ' + (driverWorkloadCounts.on_backup_rest || 0)"></span>
                <a href="/drivers" class="ml-1 px-2.5 py-1 rounded-lg bg-royal-50 hover:bg-royal-100 text-royal-800 border border-royal-200 transition">
                    All Drivers &rarr;
                </a>
            </div>
        </div>

        <div x-show="driverWorkload.length === 0" class="px-5 py-6 text-center text-xs text-slate-400">
            No field drivers matched for <strong x-text="selectedRegion"></strong>.
        </div>

        <div x-show="driverWorkload.length > 0" class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider text-[10px] border-b border-slate-200">
                    <tr>
                        <th class="py-2.5 px-4">Driver &amp; Region</th>
                        <th class="py-2.5 px-4">Assigned Truck Plate</th>
                        <th class="py-2.5 px-4 text-right">Completed (Total / Today)</th>
                        <th class="py-2.5 px-4 text-right">Pending Stops</th>
                        <th class="py-2.5 px-4 text-center">Workload Status</th>
                        <th class="py-2.5 px-4 text-right">Manifest</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-for="dw in driverWorkload" :key="'dw-' + dw.id">
                        <tr class="hover:bg-blue-50/35 transition">
                            <td class="py-2.5 px-4">
                                <div class="font-bold text-slate-900" x-text="dw.name"></div>
                                <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded bg-royal-50 text-royal-800 text-[10px] font-bold"
                                      x-text="dw.assigned_region || 'All Regions'"></span>
                            </td>
                            <td class="py-2.5 px-4">
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 font-mono font-semibold text-[11px] text-slate-700">
                                    <i data-lucide="truck" class="w-3 h-3 text-slate-500"></i>
                                    <span x-text="dw.truck_plate || 'Unassigned'"></span>
                                </span>
                            </td>
                            <td class="py-2.5 px-4 text-right font-mono">
                                <span class="font-black text-emerald-700" x-text="dw.completed_total || 0"></span>
                                <span class="text-slate-400 mx-0.5">/</span>
                                <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 font-bold text-[10px]"
                                      x-text="(dw.completed_today || 0) + ' today'"></span>
                            </td>
                            <td class="py-2.5 px-4 text-right font-mono font-black"
                                :class="(dw.pending_stops || 0) >= 4 ? 'text-rose-700' : ((dw.pending_stops || 0) > 0 ? 'text-amber-700' : 'text-emerald-700')"
                                x-text="dw.pending_stops || 0"></td>
                            <td class="py-2.5 px-4 text-center">
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-black border"
                                      :class="workloadBadgeClass(dw.workload_badge)"
                                      x-text="dw.workload_badge"></span>
                            </td>
                            <td class="py-2.5 px-4 text-right">
                                <a :href="'/drivers/' + dw.id + '/shipments'"
                                   class="px-2.5 py-1 bg-slate-100 hover:bg-royal-600 hover:text-white text-slate-700 rounded font-bold transition text-[11px]">
                                    View &rarr;
                                </a>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    <!-- 6. DIVISION-LEVEL BREAKDOWN TABLE (Paginated + Pending Sort) -->
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-xs overflow-hidden">
        <div class="p-5 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-black text-slate-900 flex items-center gap-2">
                    <i data-lucide="bar-chart-3" class="w-4 h-4 text-royal-600"></i>
                    <span>Division-Level Fulfillment Breakdown</span>
                </h2>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Detailed progress across DepEd Divisions &bull; Showing <strong x-text="selectedRegion"></strong>
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" @click="togglePendingSort()"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold border transition flex items-center gap-1.5 shadow-2xs"
                        :class="pendingSort === 'desc'
                            ? 'bg-amber-50 text-amber-900 border-amber-300 hover:bg-amber-100'
                            : 'bg-royal-50 text-royal-900 border-royal-300 hover:bg-royal-100'"
                        title="Toggle sort order by Pending deliveries">
                    <i data-lucide="arrow-up-down" class="w-3.5 h-3.5"></i>
                    <span x-text="pendingSort === 'desc' ? 'Pending: Highest → Lowest' : 'Pending: Lowest → Highest'"></span>
                </button>
                <div class="relative">
                    <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
                    <input type="text" x-model="divSearch" @input="divPage = 1" placeholder="Filter division (e.g. Bohol, Davao)..."
                           class="pl-8 pr-3 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500 w-56">
                </div>
                <span class="text-[11px] font-bold text-slate-500 bg-slate-100 px-2.5 py-1.5 rounded-lg"
                      x-text="filteredDivisions.length + ' Divisions'"></span>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider text-[10px] border-b border-slate-200">
                    <tr>
                        <th class="py-3 px-4">Division</th>
                        <th class="py-3 px-4">Region</th>
                        <th class="py-3 px-4 text-right">Total Deliveries</th>
                        <th class="py-3 px-4 text-right text-emerald-700">Done</th>
                        <th class="py-3 px-4 text-right">
                            <button type="button" @click="togglePendingSort()"
                                    class="inline-flex items-center gap-1 text-amber-700 hover:text-amber-900 font-black uppercase tracking-wider">
                                <span>Pending</span>
                                <span x-text="pendingSort === 'desc' ? '↓' : '↑'"></span>
                            </button>
                        </th>
                        <th class="py-3 px-4 text-right">Cartons</th>
                        <th class="py-3 px-4 w-44">% Completion</th>
                        <th class="py-3 px-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-if="paginatedDivisions.length === 0">
                        <tr>
                            <td colspan="8" class="py-8 px-4 text-center text-xs text-slate-400">
                                No divisions match your current filter.
                            </td>
                        </tr>
                    </template>
                    <template x-for="d in paginatedDivisions" :key="d.region + '::' + d.division">
                        <tr class="hover:bg-blue-50/40 transition">
                            <td class="py-2.5 px-4 font-bold text-slate-900" x-text="d.division"></td>
                            <td class="py-2.5 px-4">
                                <span class="px-2 py-0.5 rounded bg-royal-50 text-royal-800 text-[10px] font-bold" x-text="d.region"></span>
                            </td>
                            <td class="py-2.5 px-4 text-right font-mono font-bold text-slate-800" x-text="d.total.toLocaleString()"></td>
                            <td class="py-2.5 px-4 text-right font-mono font-bold text-emerald-700" x-text="d.done.toLocaleString()"></td>
                            <td class="py-2.5 px-4 text-right font-mono font-bold text-amber-700" x-text="d.pending.toLocaleString()"></td>
                            <td class="py-2.5 px-4 text-right font-mono text-slate-600" x-text="(d.cartons || 0).toLocaleString()"></td>
                            <td class="py-2.5 px-4">
                                <div class="flex items-center gap-2">
                                    <div class="flex-1 h-2 bg-slate-200 rounded-full overflow-hidden">
                                        <div class="h-full bg-emerald-500 rounded-full" :style="'width: ' + Math.min(100, d.pct) + '%'"></div>
                                    </div>
                                    <span class="font-mono font-bold text-[11px] w-12 text-right" x-text="d.pct.toFixed(1) + '%'"></span>
                                </div>
                            </td>
                            <td class="py-2.5 px-4 text-right">
                                <a :href="'/schools?region=' + encodeURIComponent(d.region) + '&division=' + encodeURIComponent(d.division)"
                                   class="px-2.5 py-1 bg-slate-100 hover:bg-royal-600 hover:text-white text-slate-700 rounded font-bold transition text-[11px]">
                                    Schools &rarr;
                                </a>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <!-- Pagination Controls + Page Indicator -->
        <div x-show="filteredDivisions.length > 0"
             class="px-5 py-3.5 bg-slate-50/80 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
            <div class="text-slate-500 font-medium">
                Showing
                <strong class="text-slate-800" x-text="((safeDivPage - 1) * divPerPage) + 1"></strong>&ndash;<strong class="text-slate-800" x-text="Math.min(safeDivPage * divPerPage, filteredDivisions.length)"></strong>
                of <strong class="text-slate-800" x-text="filteredDivisions.length"></strong> divisions
            </div>
            <div class="flex items-center gap-2">
                <button type="button" @click="prevDivPage()" :disabled="safeDivPage <= 1"
                        class="px-3 py-1.5 rounded-lg border font-bold transition flex items-center gap-1"
                        :class="safeDivPage <= 1 ? 'bg-slate-100 text-slate-400 border-slate-200 cursor-not-allowed' : 'bg-white text-slate-700 border-slate-300 hover:bg-royal-50 hover:text-royal-800 hover:border-royal-300'">
                    <span>&larr; Previous</span>
                </button>
                <span class="px-3 py-1.5 rounded-lg bg-royal-50 border border-royal-200 text-royal-900 font-black text-xs"
                      x-text="'Page ' + safeDivPage + ' of ' + divTotalPages"></span>
                <button type="button" @click="nextDivPage()" :disabled="safeDivPage >= divTotalPages"
                        class="px-3 py-1.5 rounded-lg border font-bold transition flex items-center gap-1"
                        :class="safeDivPage >= divTotalPages ? 'bg-slate-100 text-slate-400 border-slate-200 cursor-not-allowed' : 'bg-white text-slate-700 border-slate-300 hover:bg-royal-50 hover:text-royal-800 hover:border-royal-300'">
                    <span>Next &rarr;</span>
                </button>
            </div>
        </div>
    </div>

    <!-- MODAL: EDIT CONTRACT / DEPED DATES -->
    <div x-show="contractDatesModalOpen" x-cloak @keydown.escape.window="if (contractDatesModalOpen) contractDatesModalOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/55 backdrop-blur-xs">
        <div @click.away="contractDatesModalOpen = false"
             class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-5 py-4 bg-royal-sidebar text-white flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i data-lucide="calendar-cog" class="w-5 h-5 text-amber-300"></i>
                    <div>
                        <h3 class="text-sm font-black">DepEd Quotation &amp; Transaction Dates</h3>
                        <p class="text-[11px] text-blue-200 truncate" x-text="activeProject?.name || 'Active Contract'"></p>
                    </div>
                </div>
                <button type="button" @click="contractDatesModalOpen = false" class="text-blue-200 hover:text-white text-xl leading-none">&times;</button>
            </div>
            <form @submit.prevent="saveContractDates()" class="p-5 space-y-4 text-xs">
                <div x-show="contractDatesError" x-cloak class="p-2.5 bg-rose-50 border border-rose-200 text-rose-700 rounded-lg font-bold" x-text="contractDatesError"></div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Contract No.</label>
                    <input type="text" x-model="contractDatesForm.contract_no" placeholder="e.g. 2025-BLR4(001)-BVI-CB002"
                           class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Quotation Date</label>
                        <input type="date" x-model="contractDatesForm.quotation_date"
                               class="w-full px-2.5 py-2 border border-slate-300 rounded-lg font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Transaction Date</label>
                        <input type="date" x-model="contractDatesForm.transaction_date"
                               class="w-full px-2.5 py-2 border border-slate-300 rounded-lg font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Target Completion</label>
                        <input type="date" x-model="contractDatesForm.target_completion_date"
                               class="w-full px-2.5 py-2 border border-slate-300 rounded-lg font-mono">
                    </div>
                </div>
                <p class="text-[10px] text-slate-400">Leave any date empty to clear it. Saved directly to the active contract workspace.</p>
                <div class="pt-2 border-t border-slate-100 flex justify-end gap-2">
                    <button type="button" @click="contractDatesModalOpen = false"
                            class="px-4 py-2 bg-slate-100 hover:bg-slate-200 rounded-lg font-bold text-slate-700">Cancel</button>
                    <button type="submit" :disabled="savingContractDates"
                            class="px-4 py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-lg font-black shadow-xs disabled:opacity-60">
                        <span x-text="savingContractDates ? 'Saving...' : 'Save Dates'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: FIND AVAILABLE BACKUP & RESOLVE DELAY INCIDENT -->
    <div x-show="backupModalOpen" x-cloak @keydown.escape.window="if (backupModalOpen) backupModalOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/55 backdrop-blur-xs">
        <div @click.away="backupModalOpen = false"
             class="w-full max-w-xl bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden max-h-[90vh] flex flex-col">
            <div class="px-5 py-3.5 bg-gradient-to-r from-amber-600 via-royal-800 to-royal-sidebar text-white flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i data-lucide="shield-plus" class="w-5 h-5 text-amber-200"></i>
                    <div>
                        <h3 class="text-sm font-black">Incident Resolution &amp; Available Backup Helper</h3>
                        <p class="text-[11px] text-blue-100" x-text="(activeIncident?.region || 'All Regions') + ' • Sorted by fewest pending stops'"></p>
                    </div>
                </div>
                <button type="button" @click="backupModalOpen = false" class="text-blue-200 hover:text-white text-xl leading-none">&times;</button>
            </div>
            <div class="p-5 overflow-y-auto flex-1 space-y-4 text-xs">
                <div x-show="backupError" x-cloak class="p-2.5 bg-rose-50 border border-rose-200 text-rose-700 rounded-lg font-bold" x-text="backupError"></div>

                <!-- Incident Summary -->
                <div class="p-3 rounded-xl bg-rose-50/60 border border-rose-200 space-y-1">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="px-2 py-0.5 rounded bg-rose-100 text-rose-900 font-black text-[10px]"
                                  x-text="(activeIncident?.priority_icon || '⚠️') + ' ' + (activeIncident?.category || activeIncident?.priority_tag || 'Delay Report')"></span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black border"
                                  :class="resolutionStatusClass(activeIncident?.resolution_status || 'Open')"
                                  x-text="activeIncident?.resolution_status || 'Open'"></span>
                        </div>
                        <span class="text-[10px] font-mono text-slate-500" x-text="(activeIncident?.created_at || '').slice(0, 16).replace('T', ' ')"></span>
                    </div>
                    <div class="font-bold text-slate-900" x-text="(activeIncident?.sender_name || 'Field Driver') + (activeIncident?.school_name ? ' • ' + activeIncident.school_name : '')"></div>
                    <p class="text-[11px] text-slate-700 whitespace-pre-line" x-text="activeIncident?.message"></p>
                </div>

                <!-- Available / Light-Load Backup Drivers in Same Region -->
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <span class="font-black uppercase tracking-wider text-[10px] text-slate-600">
                            Suggested Backup Drivers (<span x-text="backupRegionLabel"></span>)
                        </span>
                        <button type="button" x-show="selectedBackupDriverId" @click="selectedBackupDriverId = ''"
                                class="text-[10px] font-bold text-slate-500 hover:text-rose-600">Clear Selection</button>
                    </div>

                    <div x-show="loadingBackups" class="p-4 text-center text-slate-400">Checking live driver workloads...</div>

                    <div x-show="!loadingBackups && backupCandidates.length === 0"
                         class="p-4 rounded-xl bg-slate-50 border border-dashed border-slate-200 text-center text-slate-500">
                        No other active drivers found. You can still mark this incident resolved with a note below.
                    </div>

                    <div x-show="!loadingBackups && backupCandidates.length > 0" class="space-y-1.5 max-h-52 overflow-y-auto pr-0.5">
                        <template x-for="cand in backupCandidates" :key="'bc-' + cand.id">
                            <label class="flex items-center justify-between gap-2 p-2.5 rounded-xl border cursor-pointer transition"
                                   :class="String(selectedBackupDriverId) === String(cand.id)
                                       ? 'bg-emerald-50 border-emerald-400 ring-1 ring-emerald-200'
                                       : 'bg-white border-slate-200 hover:bg-blue-50/40'">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <input type="radio" name="dashBackupDriver" :value="String(cand.id)" x-model="selectedBackupDriverId"
                                           class="w-4 h-4 text-emerald-600">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="font-black text-slate-900" x-text="cand.name"></span>
                                            <span x-show="cand.same_region"
                                                  class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[9px] font-black">Same Region</span>
                                            <span x-show="!cand.same_region"
                                                  class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[9px] font-bold"
                                                  x-text="cand.assigned_region || 'All Regions'"></span>
                                        </div>
                                        <div class="text-[10px] text-slate-500 font-mono truncate"
                                             x-text="(cand.truck_plate || 'Unassigned') + (cand.phone ? ' • ' + cand.phone : '')"></div>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2 flex-shrink-0">
                                    <div class="text-right">
                                        <div class="font-mono font-black text-slate-800" x-text="(cand.pending_stops || 0) + ' pending'"></div>
                                        <div class="text-[9px] text-slate-400" x-text="(cand.completed_total || 0) + ' done'"></div>
                                    </div>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black border"
                                          :class="workloadBadgeClass(cand.workload_badge)"
                                          x-text="cand.workload_badge"></span>
                                </div>
                            </label>
                        </template>
                    </div>
                </div>

                <!-- Resolution Note -->
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Resolution / Dispatch Note</label>
                    <textarea x-model="backupResolutionNote" rows="2" maxlength="500"
                              placeholder="e.g. Dispatched backup truck to transfer cargo / road cleared and route resumed..."
                              class="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500"></textarea>
                </div>

                <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-end gap-2">
                    <button type="button" @click="backupModalOpen = false"
                            class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 rounded-lg font-bold text-slate-700">Cancel</button>
                    <button type="button" :disabled="savingBackupResolution"
                            @click="submitIncidentResolution('Backup Requested')"
                            class="px-3.5 py-2 bg-amber-500 hover:bg-amber-600 text-white rounded-lg font-black shadow-xs disabled:opacity-60">
                        <span x-text="savingBackupResolution ? 'Saving...' : 'Request Backup'"></span>
                    </button>
                    <button type="button" :disabled="savingBackupResolution"
                            @click="submitIncidentResolution('Resolved')"
                            class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-black shadow-xs disabled:opacity-60">
                        <span x-text="savingBackupResolution ? 'Saving...' : 'Assign Backup & Mark Resolved'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL: ITEM CHECKLISTS (from Item Parameters & Raw Item list) -->
    <div x-show="checklistModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
        <div class="w-full max-w-4xl bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden max-h-[85vh] flex flex-col">
            <div class="px-6 py-4 bg-royal-sidebar text-white flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold">DepEd Equipment Item Checklists (Item Parameters &amp; Raw Item List)</h3>
                    <p class="text-[11px] text-blue-200">Parsed directly from deped_schools.xlsx</p>
                </div>
                <button @click="checklistModalOpen = false" class="text-blue-200 hover:text-white text-lg">&times;</button>
            </div>
            <div class="p-4 border-b bg-slate-50 flex flex-wrap items-center gap-2">
                <template x-for="lotF in checklistLotTabs" :key="lotF">
                    <button @click="checklistLotFilter = lotF"
                            class="px-3 py-1 rounded-lg text-xs font-bold"
                            :class="checklistLotFilter === lotF ? 'bg-royal-600 text-white' : 'bg-white border border-slate-200 text-slate-700'"
                            x-text="lotF"></button>
                </template>
            </div>
            <div class="overflow-y-auto flex-1">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-100 text-slate-600 uppercase text-[10px] sticky top-0">
                        <tr>
                            <th class="py-2.5 px-3">Lot</th>
                            <th class="py-2.5 px-3">Key Stage</th>
                            <th class="py-2.5 px-3">Item Description</th>
                            <th class="py-2.5 px-3 text-right">Cartons</th>
                            <th class="py-2.5 px-3 text-right">Total CBM</th>
                            <th class="py-2.5 px-3 text-right">Gross Wt (kg)</th>
                            <th class="py-2.5 px-3">Source</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="it in filteredChecklists" :key="it.id">
                            <tr class="hover:bg-slate-50">
                                <td class="py-2 px-3 font-bold text-royal-800 whitespace-nowrap" x-text="it.lot_no"></td>
                                <td class="py-2 px-3 text-slate-600 whitespace-nowrap" x-text="it.key_stage"></td>
                                <td class="py-2 px-3 font-semibold text-slate-900" x-text="it.item_name"></td>
                                <td class="py-2 px-3 text-right font-mono" x-text="(it.total_carton || it.total_qty || 0).toLocaleString()"></td>
                                <td class="py-2 px-3 text-right font-mono" x-text="Number(it.total_cbm || 0).toFixed(2)"></td>
                                <td class="py-2 px-3 text-right font-mono" x-text="Number(it.total_gross_wt_kg || it.gross_wt_kg || 0).toLocaleString()"></td>
                                <td class="py-2 px-3 text-[10px] text-slate-400" x-text="it.source_sheet"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<script>
function dashboardAnalytics() {
    return {
        authUser: window.__GKE_USER__ || null,
        activeProject: window.__GKE_PROJECT__ || null,
        regionTabs: ['All Regions'],
        selectedRegion: 'All Regions',
        isRegionLocked: false,
        lockedRegion: '',
        loaded: false,
        summary: {},
        regionalCards: [],
        divisions: [],
        dynamicLots: [],
        activeDelays: [],
        priorityMessages: [],
        priorityUnreadCount: 0,
        driverWorkload: [],
        driverWorkloadCounts: { total: 0, available: 0, active: 0, heavy_load: 0, on_backup_rest: 0 },
        contractDatesModalOpen: false,
        savingContractDates: false,
        contractDatesError: '',
        contractDatesForm: {
            contract_no: '',
            quotation_date: '',
            transaction_date: '',
            target_completion_date: ''
        },
        backupModalOpen: false,
        activeIncident: null,
        backupRegionLabel: 'All Regions',
        backupCandidates: [],
        loadingBackups: false,
        selectedBackupDriverId: '',
        backupResolutionNote: '',
        savingBackupResolution: false,
        backupError: '',
        lots: {
            lot2: { cartons: 0, cbm: 0, gross_wt: 0 },
            lot9: { cartons: 0, cbm: 0, gross_wt: 0 },
            lot11: { cartons: 0, cbm: 0, gross_wt: 0 }
        },
        activeTotals: { total: 0, done: 0, pending: 0, pct: 0, cartons: 0 },
        divSearch: '',
        divPage: 1,
        divPerPage: 6,
        pendingSort: 'desc',
        uploadingExcel: false,
        checklistModalOpen: false,
        checklists: [],
        checklistLotFilter: 'All',

        get canEditContractDates() {
            if (!this.authUser) return false;
            if (String(this.authUser.role || '').toLowerCase() === 'super admin') return true;
            const p = this.authUser.permissions || {};
            return Boolean(p.manage_shipments || p.manage_routes || p.manage_users);
        },
        get canResolveIncidents() {
            const r = String(this.authUser?.role || '').toLowerCase();
            return Boolean(this.authUser) && !r.includes('driver');
        },
        formatDateDisplay(d) {
            if (!d) return 'Not set';
            return String(d).slice(0, 10);
        },
        workloadBadgeClass(badge) {
            if (badge === 'Available') return 'bg-emerald-100 text-emerald-800 border-emerald-200';
            if (badge === 'Active') return 'bg-blue-100 text-blue-800 border-blue-200';
            if (badge === 'Heavy Load') return 'bg-rose-100 text-rose-800 border-rose-200';
            return 'bg-slate-100 text-slate-700 border-slate-200';
        },
        resolutionStatusClass(st) {
            if (st === 'Resolved') return 'bg-emerald-100 text-emerald-800 border-emerald-300';
            if (st === 'Backup Requested') return 'bg-sky-100 text-sky-900 border-sky-300';
            return 'bg-rose-100 text-rose-800 border-rose-300';
        },
        openContractDatesModal() {
            this.contractDatesForm = {
                contract_no: this.activeProject?.contract_no || '',
                quotation_date: (this.activeProject?.quotation_date || '').slice(0, 10),
                transaction_date: (this.activeProject?.transaction_date || '').slice(0, 10),
                target_completion_date: (this.activeProject?.target_completion_date || '').slice(0, 10)
            };
            this.contractDatesError = '';
            this.contractDatesModalOpen = true;
            this.$nextTick(() => lucide.createIcons());
        },
        async saveContractDates() {
            if (!this.activeProject?.id) return;
            this.savingContractDates = true;
            this.contractDatesError = '';
            try {
                const res = await fetch('/api/v1/projects/' + encodeURIComponent(this.activeProject.id), {
                    method: 'PATCH',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(this.contractDatesForm)
                });
                const data = await res.json();
                if (!res.ok) {
                    this.contractDatesError = data.error || 'Failed to save contract dates.';
                    return;
                }
                if (data.project) {
                    this.activeProject = { ...this.activeProject, ...data.project };
                    window.__GKE_PROJECT__ = this.activeProject;
                }
                this.contractDatesModalOpen = false;
                window.gkeNotify?.('DepEd contract dates updated successfully.', 'success', 'Contract Dates Saved');
            } catch (err) {
                this.contractDatesError = err?.message || 'Network error while saving dates.';
            } finally {
                this.savingContractDates = false;
            }
        },
        async openBackupResolutionModal(pm) {
            this.activeIncident = pm;
            this.backupRegionLabel = pm.region || 'All Regions';
            this.selectedBackupDriverId = pm.backup_driver_id ? String(pm.backup_driver_id) : '';
            this.backupResolutionNote = pm.resolution_note || '';
            this.backupCandidates = [];
            this.backupError = '';
            this.backupModalOpen = true;
            this.loadingBackups = true;
            this.$nextTick(() => lucide.createIcons());
            try {
                const res = await fetch(`/api/v1/field-delays/${encodeURIComponent(pm.delay_id)}/backup-candidates`);
                if (res.ok) {
                    const data = await res.json();
                    this.backupCandidates = data.candidates || [];
                    if (data.region) this.backupRegionLabel = data.region;
                    if (!this.selectedBackupDriverId && this.backupCandidates.length > 0 && this.backupCandidates[0].recommended) {
                        this.selectedBackupDriverId = String(this.backupCandidates[0].id);
                    }
                }
            } catch (_) {
            } finally {
                this.loadingBackups = false;
            }
        },
        async submitIncidentResolution(targetStatus) {
            if (!this.activeIncident?.delay_id) return;
            this.savingBackupResolution = true;
            this.backupError = '';
            try {
                const res = await fetch(`/api/v1/field-delays/${encodeURIComponent(this.activeIncident.delay_id)}/resolve`, {
                    method: 'PATCH',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        resolution_status: targetStatus,
                        backup_driver_id: this.selectedBackupDriverId ? Number(this.selectedBackupDriverId) : null,
                        resolution_note: this.backupResolutionNote
                    })
                });
                const data = await res.json();
                if (!res.ok) {
                    this.backupError = data.error || 'Failed to update incident status.';
                    return;
                }
                this.backupModalOpen = false;
                this.activeIncident = null;
                await this.fetchAnalytics();
                const msg = targetStatus === 'Resolved'
                    ? 'Incident marked Resolved and regional chat notified.'
                    : 'Backup driver requested and logged on this delay report.';
                window.gkeNotify?.(msg, 'success', targetStatus === 'Resolved' ? 'Incident Resolved' : 'Backup Requested');
            } catch (err) {
                this.backupError = err?.message || 'Network error while updating incident.';
            } finally {
                this.savingBackupResolution = false;
            }
        },

        lotCardBg(idx) {
            const p = [
                'from-blue-50 to-white border-blue-200/80',
                'from-emerald-50 to-white border-emerald-200/80',
                'from-amber-50 to-white border-amber-200/80',
                'from-indigo-50 to-white border-indigo-200/80',
                'from-purple-50 to-white border-purple-200/80',
                'from-cyan-50 to-white border-cyan-200/80'
            ];
            return p[idx % p.length];
        },
        lotBadgeBg(idx) {
            const p = ['bg-royal-700', 'bg-emerald-700', 'bg-amber-600', 'bg-indigo-700', 'bg-purple-700', 'bg-cyan-700'];
            return p[idx % p.length];
        },
        lotAccentText(idx) {
            const p = ['text-royal-700', 'text-emerald-700', 'text-amber-800', 'text-indigo-700', 'text-purple-700', 'text-cyan-700'];
            return p[idx % p.length];
        },
        get checklistLotTabs() {
            const unique = [...new Set(this.checklists.map(i => i.lot_no).filter(Boolean))];
            return ['All', ...unique];
        },

        get filteredDivisions() {
            const q = this.divSearch.toLowerCase().trim();
            const list = !q
                ? [...this.divisions]
                : this.divisions.filter(d =>
                    (d.division || '').toLowerCase().includes(q) || (d.region || '').toLowerCase().includes(q)
                );
            const dir = this.pendingSort === 'asc' ? 1 : -1;
            list.sort((a, b) => {
                const diff = (Number(a.pending || 0) - Number(b.pending || 0)) * dir;
                if (diff !== 0) return diff;
                return String(a.division || '').localeCompare(String(b.division || ''));
            });
            return list;
        },
        get divTotalPages() {
            return Math.max(1, Math.ceil(this.filteredDivisions.length / this.divPerPage));
        },
        get safeDivPage() {
            return Math.min(Math.max(1, this.divPage), this.divTotalPages);
        },
        get paginatedDivisions() {
            const start = (this.safeDivPage - 1) * this.divPerPage;
            return this.filteredDivisions.slice(start, start + this.divPerPage);
        },
        togglePendingSort() {
            this.pendingSort = this.pendingSort === 'desc' ? 'asc' : 'desc';
            this.divPage = 1;
        },
        prevDivPage() {
            if (this.safeDivPage > 1) this.divPage = this.safeDivPage - 1;
        },
        nextDivPage() {
            if (this.safeDivPage < this.divTotalPages) this.divPage = this.safeDivPage + 1;
        },
        get filteredChecklists() {
            if (this.checklistLotFilter === 'All') return this.checklists;
            return this.checklists.filter(i => i.lot_no === this.checklistLotFilter);
        },

        async init() {
            if (this.authUser && this.authUser.role === 'Region Coordinator' && this.authUser.assigned_region && this.authUser.assigned_region !== 'All Regions') {
                this.isRegionLocked = true;
                this.lockedRegion = this.authUser.assigned_region;
                this.selectedRegion = this.authUser.assigned_region;
            }
            await this.fetchAnalytics();
            this.$nextTick(() => lucide.createIcons());
        },
        async selectRegion(reg) {
            this.selectedRegion = reg;
            this.divPage = 1;
            await this.fetchAnalytics();
        },
        async fetchAnalytics() {
            const params = new URLSearchParams();
            if (this.selectedRegion && this.selectedRegion !== 'All Regions') {
                params.set('region', this.selectedRegion);
            }
            const res = await fetch('/api/v1/dashboard/analytics?' + params.toString());
            if (!res.ok) return;
            const data = await res.json();
            if (data.project) this.activeProject = data.project;
            const dynRegions = Array.isArray(data.regions) ? data.regions : [];
            this.regionTabs = ['All Regions', ...dynRegions];
            if (this.selectedRegion !== 'All Regions' && !dynRegions.includes(this.selectedRegion) && !this.isRegionLocked) {
                this.selectedRegion = 'All Regions';
            }
            this.summary = data.summary || {};
            this.regionalCards = data.regionalCards || [];
            this.divisions = data.divisions || [];
            this.dynamicLots = data.dynamicLots || [];
            this.activeDelays = data.activeDelays || [];
            this.priorityMessages = data.priorityMessages || [];
            this.priorityUnreadCount = Number(data.priorityUnreadCount || 0);
            this.driverWorkload = data.driverWorkload || [];
            this.driverWorkloadCounts = data.driverWorkloadCounts || { total: 0, available: 0, active: 0, heavy_load: 0, on_backup_rest: 0 };
            this.lots = data.lots || this.lots;
            this.activeTotals = data.activeTotals || this.activeTotals;
            this.loaded = true;
            this.$nextTick(() => lucide.createIcons());
        },
        async openChecklistModal() {
            this.checklistModalOpen = true;
            if (this.checklists.length === 0) {
                const res = await fetch('/api/v1/item-checklists');
                if (res.ok) {
                    const data = await res.json();
                    this.checklists = data.items || [];
                }
            }
        },
        async uploadExcel(event) {
            const file = event.target.files?.[0];
            if (!file) return;
            this.uploadingExcel = true;
            try {
                const buf = await file.arrayBuffer();
                const pid = this.activeProject?.id ? `?project_id=${encodeURIComponent(this.activeProject.id)}` : '';
                const res = await fetch('/api/v1/excel/import' + pid, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/octet-stream', 'X-Filename': encodeURIComponent(file.name) },
                    body: buf
                });
                const data = await res.json();
                if (!res.ok) {
                    window.gkeNotify?.(data.error || 'Excel import failed', 'error', 'Import Failed');
                } else {
                    const regText = Array.isArray(data.detectedRegions) && data.detectedRegions.length
                        ? ` across ${data.detectedRegions.length} region(s)`
                        : '';
                    window.gkeNotify?.(`Imported into ${this.activeProject?.code || 'Project'} (${file.name}): ${data.schoolsUpserted.toLocaleString()} schools${regText}.`, 'success', 'Excel Imported');
                    await this.fetchAnalytics();
                }
            } catch (err) {
                window.gkeNotify?.('Error uploading Excel file: ' + err.message, 'error', 'Upload Error');
            } finally {
                this.uploadingExcel = false;
                event.target.value = '';
            }
        }
    };
}
</script>
@endsection
