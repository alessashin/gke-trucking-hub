@extends('layouts.admin')

@section('title', 'Master School Directory')
@section('page_title', 'Beneficiary School Directory & Delivery Status Ledger')

@section('content')
<div class="space-y-5" x-data="schoolsDirectory()" x-init="init()">

    <!-- Header Toolbar with Excel Import/Export -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 p-5 bg-white rounded-xl shadow-xs border border-slate-200/80">
        <div>
            <h3 class="text-base font-black text-slate-900">
                <span x-text="(activeProject?.name || 'DepEd') + ' — Master School Directory'"></span>
            </h3>
            <p class="text-xs text-slate-500 mt-0.5">
                Showing <strong x-text="schools.length"></strong> of <strong x-text="total.toLocaleString()"></strong> matching schools across <strong x-text="regions.length"></strong> detected region(s)
                <span class="text-slate-400">&bull;</span>
                Remarks &amp; Authorization inline-editable
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button x-show="canAddSchool" x-cloak type="button" @click.stop="openAddModal()"
                    class="flex items-center gap-1.5 px-3 py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-lg text-xs font-bold transition shadow-xs">
                <i data-lucide="plus-circle" class="w-4 h-4"></i>
                <span>+ Add School</span>
            </button>
            <label class="cursor-pointer flex items-center gap-1.5 px-3 py-2 bg-royal-50 hover:bg-royal-100 text-royal-800 border border-royal-200 rounded-lg text-xs font-bold transition">
                <i data-lucide="upload" class="w-4 h-4"></i>
                <span x-text="uploading ? 'Importing...' : 'Upload Excel (.xlsx)'"></span>
                <input type="file" accept=".xlsx,.xls" class="hidden" @change="uploadExcel($event)">
            </label>
            <a :href="'/api/v1/excel/export' + (selectedRegion && selectedRegion !== 'All Regions' && selectedRegion !== 'NATIONWIDE' ? '?region=' + encodeURIComponent(selectedRegion) : '')"
               class="flex items-center gap-1.5 px-3 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-bold transition shadow-xs">
                <i data-lucide="file-spreadsheet" class="w-4 h-4"></i>
                <span>Export Updated Status (.xlsx)</span>
            </a>
        </div>
    </div>

    <div x-show="toast" x-cloak class="p-3 bg-emerald-50 border border-emerald-300 text-emerald-900 rounded-xl text-xs font-bold flex justify-between items-center shadow-xs">
        <span x-text="toast"></span>
        <button @click="toast = ''" class="text-base leading-none">&times;</button>
    </div>

    <!-- Empty Contract Notice (when no Excel uploaded yet) -->
    <div x-show="!loading && regions.length === 0 && total === 0" x-cloak
         class="p-5 bg-blue-50/70 border border-dashed border-royal-300 rounded-xl text-center space-y-1.5">
        <div class="text-xs font-black text-royal-900">No regions loaded yet &mdash; Upload this contract's Excel file or add a school manually</div>
        <p class="text-[11px] text-slate-500">Click <strong>+ Add School</strong> or <strong>Upload Excel (.xlsx)</strong> above to populate regions, divisions, lots, and schools for <strong x-text="activeProject?.name || 'this workspace'"></strong>.</p>
    </div>

    <!-- Filters Bar (Search + Region + Division + Status + Remarks/Authorization) -->
    <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80 grid grid-cols-1 md:grid-cols-12 gap-3 text-xs">
        <div class="md:col-span-4 relative">
            <i data-lucide="search" class="absolute w-4 h-4 -translate-y-1/2 left-3 top-1/2 text-slate-400"></i>
            <input type="text" x-model="search" @keydown.enter="page = 1; loadSchools()"
                   placeholder="Search 6-digit School ID, Name, Remarks, Authorization..."
                   class="w-full py-2 pl-9 pr-3 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500" />
        </div>

        <div class="md:col-span-2">
            <select x-model="selectedRegion" :disabled="isRegionLocked" @change="selectedDivision = ''; page = 1; loadSchools()"
                    class="w-full py-2 px-2.5 bg-slate-50 border border-slate-200 rounded-lg font-semibold text-slate-700">
                <option value="All Regions" x-text="'All Regions (' + regions.length + ')'">All Regions</option>
                <template x-for="reg in regions" :key="reg">
                    <option :value="reg" x-text="reg"></option>
                </template>
            </select>
        </div>

        <div class="md:col-span-2">
            <select x-model="selectedDivision" @change="page = 1; loadSchools()"
                    class="w-full py-2 px-2.5 bg-slate-50 border border-slate-200 rounded-lg font-semibold text-slate-700">
                <option value="">All Divisions</option>
                <template x-for="div in divisions" :key="div">
                    <option :value="div" x-text="div"></option>
                </template>
            </select>
        </div>

        <div class="md:col-span-1">
            <select x-model="selectedStatus" @change="page = 1; loadSchools()"
                    class="w-full py-2 px-2 bg-slate-50 border border-slate-200 rounded-lg font-semibold text-slate-700">
                <option value="">All Status</option>
                <option value="Done">Done</option>
                <option value="In-Transit">In-Transit</option>
                <option value="Pending">Pending</option>
                <option value="Rejected">Rejected</option>
            </select>
        </div>

        <div class="md:col-span-2">
            <select x-model="selectedAuthFilter" @change="page = 1; loadSchools()"
                    class="w-full py-2 px-2.5 bg-slate-50 border border-slate-200 rounded-lg font-semibold text-slate-700">
                <option value="">All Remarks &amp; Auth</option>
                <option value="with_auth">Has Authorization Note</option>
                <option value="with_designation">With Designation / Auth</option>
                <option value="needs_auth">Needs Auth / Lacking ID / Pic</option>
                <option value="delivered_remarks">Remarks: Delivered</option>
                <option value="not_delivered_remarks">Remarks: Not yet delivered</option>
            </select>
        </div>

        <div class="md:col-span-1">
            <button @click="page = 1; loadSchools()" class="w-full py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-lg font-bold transition">
                Filter
            </button>
        </div>
    </div>

    <!-- Schools Table -->
    <div class="bg-white rounded-xl shadow-xs border border-slate-200/80 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider text-[10px] border-b border-slate-200">
                    <tr>
                        <th class="py-3 px-3.5">School ID &amp; Name</th>
                        <th class="py-3 px-3.5">Region / Division</th>
                        <th class="py-3 px-3.5">Lots &amp; Cartons / Receiver</th>
                        <th class="py-3 px-3.5">Status</th>
                        <th class="py-3 px-3.5 whitespace-nowrap">Signed Docs / Paper Date</th>
                        <th class="py-3 px-3.5 min-w-[180px]">REMARKS (Editable)</th>
                        <th class="py-3 px-3.5 min-w-[200px]">AUTHORIZATION (Editable)</th>
                        <th class="py-3 px-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-if="loading">
                        <tr>
                            <td colspan="8" class="py-10 text-center text-slate-400 font-semibold">Loading DepEd schools...</td>
                        </tr>
                    </template>
                    <template x-if="!loading && schools.length === 0">
                        <tr>
                            <td colspan="8" class="py-10 text-center text-slate-400 font-semibold"
                                x-text="regions.length === 0 ? 'No regions loaded yet — Upload this contract\'s Excel file to populate its regions and schools.' : 'No schools match your current search/filter.'"></td>
                        </tr>
                    </template>
                    <template x-for="s in schools" :key="s.id">
                        <tr class="hover:bg-blue-50/30 transition align-top">
                            <td class="py-3 px-3.5">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="px-1.5 py-0.5 bg-royal-100 text-royal-800 rounded font-mono font-bold text-[10px]" x-text="s.school_id"></span>
                                    <span x-show="s.pin_verified" class="text-[9px] text-emerald-700 font-bold" title="GPS Pin Verified">✓ GPS</span>
                                    <span x-show="s.latest_delay" x-cloak
                                          class="px-1.5 py-0.5 rounded bg-amber-100 border border-amber-300 text-amber-950 font-black text-[9px]"
                                          :title="(s.latest_delay?.notes || '') + ' (' + (s.latest_delay?.reported_at || '').slice(0, 16).replace('T', ' ') + ')'"
                                          x-text="(s.latest_delay?.icon || '⚠️') + ' ' + (s.latest_delay?.category || 'Delayed')"></span>
                                </div>
                                <button type="button" @click="openInspectModal(s)"
                                        class="text-left font-bold text-slate-900 hover:text-royal-700 hover:underline mt-1 leading-snug block"
                                        x-text="s.school_name" title="Inspect school details, GPS pin & live weather"></button>
                                <div class="text-[10px] text-slate-400 truncate max-w-[220px]" x-text="s.municipality + ', ' + s.division"></div>
                            </td>
                            <td class="py-3 px-3.5 whitespace-nowrap">
                                <div class="font-bold text-slate-800" x-text="s.region"></div>
                                <div class="text-slate-600 text-[11px]" x-text="s.division"></div>
                                <div class="text-[10px] text-slate-400" x-text="s.municipality"></div>
                            </td>
                            <td class="py-3 px-3.5">
                                <div class="font-bold text-amber-800 text-[10px]" x-text="(s.assigned_lots_label || s.lot_no || 'NO LOTS ASSIGNED') + ' (' + (s.total_cartons || 0) + ' ctns)'"></div>
                                <div class="flex flex-wrap gap-1 mt-1" x-show="s.lot_allocations && Object.keys(s.lot_allocations).length > 0">
                                    <template x-for="[lotKey, lotQty] in Object.entries(s.lot_allocations || {})" :key="lotKey">
                                        <span class="px-1.5 py-0.2 rounded bg-blue-50 text-royal-800 border border-blue-200 font-mono font-bold text-[9px]"
                                              x-text="lotKey + ': ' + lotQty"></span>
                                    </template>
                                </div>
                                <div class="font-semibold text-slate-800 text-[11px] mt-1 truncate max-w-[170px]" x-text="s.received_by || s.contact_person || '—'"></div>
                                <div class="font-mono text-[10px] text-slate-500" x-text="(s.received_contact || s.contact_number || '—') + (s.date_received ? ' • ' + s.date_received : '')"></div>
                            </td>
                            <td class="py-3 px-3.5 whitespace-nowrap">
                                <select :value="normalizeStatus(s.delivery_status)" @change="updateSchoolField(s, { delivery_status: $event.target.value })"
                                        class="px-2 py-1 rounded-lg text-[11px] font-bold border"
                                        :class="{
                                            'bg-emerald-50 border-emerald-300 text-emerald-800': normalizeStatus(s.delivery_status) === 'Done',
                                            'bg-blue-50 border-blue-300 text-blue-800': normalizeStatus(s.delivery_status) === 'In-Transit',
                                            'bg-rose-50 border-rose-300 text-rose-800': normalizeStatus(s.delivery_status) === 'Rejected',
                                            'bg-amber-50 border-amber-300 text-amber-800': normalizeStatus(s.delivery_status) === 'Pending'
                                        }">
                                    <option value="Pending">Pending</option>
                                    <option value="In-Transit">In-Transit</option>
                                    <option value="Done">Done</option>
                                    <option value="Rejected">Rejected</option>
                                </select>
                                <div x-show="normalizeStatus(s.delivery_status) === 'Done' && s.delivered_at"
                                     class="mt-1 text-[10px] text-slate-500 font-medium"
                                     x-text="'Delivered: ' + formatDateTimeDisplay(s.delivered_at)"></div>
                            </td>
                            <!-- SIGNED DOCS / PHYSICAL PAPER TURNOVER DATE COLUMN -->
                            <td class="py-3 px-3.5 whitespace-nowrap">
                                <template x-if="normalizeStatus(s.delivery_status) !== 'Done' && !s.delivered_at">
                                    <span class="text-slate-400 font-semibold">&mdash;</span>
                                </template>
                                <template x-if="normalizeStatus(s.delivery_status) === 'Done' || s.delivered_at">
                                    <div>
                                        <template x-if="s.paper_turnover_status === 'Received by Coordinator'">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-100 border border-emerald-300 text-emerald-900 text-[10px] font-black"
                                                  :title="s.paper_turnover_date ? ('Received: ' + formatDateTimeDisplay(s.paper_turnover_date)) : 'Received by Coordinator'">
                                                <span>✓</span>
                                                <span x-text="formatShortDateDisplay(s.paper_turnover_date)"></span>
                                            </span>
                                        </template>
                                        <template x-if="s.paper_turnover_status !== 'Received by Coordinator'">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-amber-100 border border-amber-300 text-amber-900 text-[10px] font-black">
                                                Pending Hardcopy
                                            </span>
                                        </template>
                                    </div>
                                </template>
                            </td>
                            <!-- INLINE EDITABLE REMARKS COLUMN -->
                            <td class="py-3 px-3.5">
                                <div class="flex items-center gap-1">
                                    <input type="text" x-model="s.remarks" list="remarksPresets"
                                           @keydown.enter="saveRowNotes(s)"
                                           placeholder="Delivered / Not yet delivered..."
                                           class="w-full px-2 py-1 text-[11px] bg-slate-50 border border-slate-200 rounded focus:bg-white focus:outline-none focus:ring-2 focus:ring-royal-500" />
                                </div>
                            </td>
                            <!-- INLINE EDITABLE AUTHORIZATION COLUMN -->
                            <td class="py-3 px-3.5">
                                <div class="flex items-center gap-1">
                                    <input type="text" x-model="s.authorization" list="authPresets"
                                           @keydown.enter="saveRowNotes(s)"
                                           placeholder="WITH DESIGNATION, LACKING 1 I.D..."
                                           class="w-full px-2 py-1 text-[11px] rounded border focus:bg-white focus:outline-none focus:ring-2 focus:ring-royal-500"
                                           :class="s.authorization ? (/need|lacking|waiting|no /i.test(s.authorization) ? 'bg-amber-50 border-amber-300 text-amber-900 font-semibold' : 'bg-indigo-50 border-indigo-200 text-indigo-900 font-semibold') : 'bg-slate-50 border-slate-200 text-slate-700'" />
                                    <button @click="saveRowNotes(s)" title="Save Remarks & Authorization"
                                            class="px-2 py-1 bg-royal-600 hover:bg-royal-700 text-white rounded text-[10px] font-bold flex-shrink-0 transition">
                                        Save
                                    </button>
                                </div>
                            </td>
                            <td class="py-3 px-3.5 text-right whitespace-nowrap space-y-1">
                                <div class="flex items-center justify-end gap-1">
                                    <button x-show="canAddSchool" type="button" @click.stop="openEditModal(s)"
                                            class="px-2 py-1 bg-emerald-50 hover:bg-emerald-100 text-emerald-900 border border-emerald-200 rounded font-bold text-[10px]">
                                        Edit
                                    </button>
                                    <button type="button" @click="openInspectModal(s)"
                                            class="px-2 py-1 bg-sky-50 hover:bg-sky-100 text-sky-900 border border-sky-200 rounded font-bold text-[10px]">
                                        Inspect
                                    </button>
                                    <a :href="'/pod-audit?school=' + encodeURIComponent(s.school_id)"
                                       class="px-2 py-1 bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-200 rounded font-bold text-[10px]">
                                        Audit
                                    </a>
                                    <a :href="'/reports/pdf-collage/' + encodeURIComponent(s.school_id)" target="_blank"
                                       class="px-2 py-1 bg-royal-50 hover:bg-royal-100 text-royal-800 border border-royal-200 rounded font-bold text-[10px]">
                                        Collage
                                    </a>
                                    <a :href="'/routes?pin_school=' + encodeURIComponent(s.school_id)"
                                       class="px-2 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded font-bold text-[10px]">
                                        Pin
                                    </a>
                                </div>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <datalist id="remarksPresets">
            <option value="Delivered"></option>
            <option value="Not yet delivered"></option>
            <option value="Delivered & IAR wet-ink signed"></option>
            <option value="Partially delivered"></option>
            <option value="Rescheduled - Weather / Road access"></option>
        </datalist>
        <datalist id="authPresets">
            <option value="WITH DESIGNATION"></option>
            <option value="WITH AUTHORIZATION"></option>
            <option value="w/ hand written authorization"></option>
            <option value="NEED DESIGNATION/AUTHORIZATION"></option>
            <option value="AUTHORIZATION FROM AO"></option>
            <option value="LACKING 1 I.D"></option>
            <option value="waiting picture"></option>
            <option value="no picture sent yet"></option>
        </datalist>

        <!-- Pagination -->
        <div class="p-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-xs">
            <button @click="if (page > 1) { page--; loadSchools(); }" :disabled="page <= 1"
                    class="px-3 py-1.5 bg-white border border-slate-300 rounded-lg font-bold text-slate-700 disabled:opacity-40">
                &larr; Previous
            </button>
            <span class="font-semibold text-slate-600">
                Page <strong x-text="page"></strong> of <strong x-text="Math.max(1, Math.ceil(total / limit))"></strong>
                (<span x-text="total.toLocaleString()"></span> schools)
            </span>
            <button @click="if (page * limit < total) { page++; loadSchools(); }" :disabled="page * limit >= total"
                    class="px-3 py-1.5 bg-white border border-slate-300 rounded-lg font-bold text-slate-700 disabled:opacity-40">
                Next &rarr;
            </button>
        </div>
    </div>

    <!-- MODAL: + ADD SCHOOL MANUALLY (Closes ONLY on Cancel, Close ×, Escape, or Successful Save) -->
    <div x-show="addModalOpen" x-cloak @keydown.escape.window="if (addModalOpen && !savingSchool) closeAddModal()"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
        <div @click.stop
             class="w-full max-w-3xl max-h-[90vh] bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden flex flex-col">
            <!-- Modal Header -->
            <div class="px-6 py-4 bg-royal-sidebar text-white flex items-center justify-between flex-shrink-0">
                <div class="flex items-center gap-2.5">
                    <div class="p-2 rounded-lg bg-blue-500/25 border border-blue-400/30 text-blue-200">
                        <i data-lucide="school" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-black" x-text="editingSchoolId ? ('Edit Beneficiary School — ' + addForm.school_id) : '+ Add Beneficiary School Manually'"></h3>
                        <p class="text-[11px] text-blue-200">
                            Scoped to <strong x-text="activeProject?.name || 'Active Project'"></strong>
                            <span x-show="isRegionLocked"> &bull; Locked to <strong x-text="authUser?.assigned_region"></strong></span>
                        </p>
                    </div>
                </div>
                <button type="button" @click="closeAddModal()" class="text-blue-200 hover:text-white text-xl leading-none px-1">&times;</button>
            </div>

            <!-- Modal Form Body (Enter inside inputs will not prematurely submit/close modal) -->
            <form x-ref="addFormBody" @submit.prevent="submitAddSchool()" @keydown.enter.prevent="if ($event.target?.tagName === 'BUTTON') $event.target.click()" class="flex-1 overflow-y-auto p-6 space-y-5 text-xs">
                <div x-show="addError" x-cloak class="p-3 bg-rose-50 border border-rose-300 text-rose-800 rounded-xl font-bold flex items-start gap-2">
                    <i data-lucide="alert-circle" class="w-4 h-4 mt-0.5 flex-shrink-0"></i>
                    <span x-text="addError"></span>
                </div>

                <!-- Section 1: School Identity -->
                <div class="space-y-3">
                    <div class="text-[10px] font-black uppercase tracking-wider text-royal-700 border-b border-slate-100 pb-1">
                        1. School Identity
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">DepEd School ID (6 digits) *</label>
                            <input type="text" x-model="addForm.school_id"
                                   :readonly="Boolean(editingSchoolId)"
                                   @input="if (!editingSchoolId) onSchoolIdInput()"
                                   inputmode="numeric" maxlength="6" pattern="[0-9]{6}" required
                                   placeholder="e.g. 131234"
                                   class="w-full px-3 py-2 border rounded-lg font-mono font-bold tracking-wider focus:outline-none focus:ring-2"
                                   :class="editingSchoolId
                                       ? 'border-slate-300 bg-slate-100 text-slate-600 cursor-not-allowed'
                                       : (schoolIdDuplicate
                                           ? 'border-rose-500 bg-rose-50 text-rose-900 focus:ring-rose-500'
                                           : (addForm.school_id.length === 0
                                               ? 'border-slate-300 focus:ring-royal-500'
                                               : (/^\d{6}$/.test(addForm.school_id)
                                                   ? 'border-emerald-400 bg-emerald-50/40 text-emerald-900 focus:ring-emerald-500'
                                                   : 'border-amber-400 bg-amber-50/40 text-amber-900 focus:ring-amber-500')))">
                            <p class="text-[10px] mt-1 leading-snug"
                               :class="editingSchoolId
                                   ? 'text-slate-400'
                                   : (schoolIdDuplicate
                                       ? 'text-rose-600 font-bold'
                                       : (addForm.school_id.length > 0 && !/^\d{6}$/.test(addForm.school_id)
                                           ? 'text-amber-700 font-semibold'
                                           : (/^\d{6}$/.test(addForm.school_id) && !schoolIdChecking ? 'text-emerald-700 font-semibold' : 'text-slate-400')))"
                               x-text="editingSchoolId
                                   ? 'DepEd School ID is fixed for this record'
                                   : (schoolIdDuplicate
                                       ? ('⚠ Already assigned to ' + schoolIdDuplicate.school_name + ' in this contract')
                                       : (schoolIdChecking
                                           ? 'Checking School ID availability...'
                                           : (addForm.school_id.length === 6
                                               ? '✓ Available 6-digit DepEd School ID'
                                               : 'Must be exactly 6 numeric digits (' + addForm.school_id.length + '/6)')))"></p>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-bold text-slate-700 mb-1">School Name *</label>
                            <input type="text" x-model="addForm.school_name" required
                                   placeholder="e.g. Koronadal Central Elementary School"
                                   class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500">
                        </div>
                    </div>
                </div>

                <!-- Section 2: Geographic Location -->
                <div class="space-y-3">
                    <div class="text-[10px] font-black uppercase tracking-wider text-royal-700 border-b border-slate-100 pb-1">
                        2. Geographic Location &amp; Address
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">
                                Region *
                                <span x-show="isRegionLocked" class="ml-1 px-1.5 py-0.5 bg-amber-100 text-amber-800 rounded text-[9px] font-bold">Region Locked</span>
                            </label>
                            <select x-model="addForm.region" :disabled="isRegionLocked" required
                                    class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-royal-500 disabled:bg-slate-100 disabled:text-slate-500">
                                <option value="" disabled>-- Select Region --</option>
                                <template x-if="isRegionLocked && !regions.includes(authUser?.assigned_region)">
                                    <option :value="authUser?.assigned_region" x-text="authUser?.assigned_region"></option>
                                </template>
                                <template x-for="reg in regions" :key="reg">
                                    <option :value="reg" x-text="reg"></option>
                                </template>
                                <template x-if="!isRegionLocked">
                                    <option value="__NEW__">+ Other / Type New Region...</option>
                                </template>
                            </select>

                            <div x-show="!isRegionLocked && addForm.region === '__NEW__'" x-cloak class="mt-2">
                                <input type="text" x-model="addForm.new_region"
                                       :required="!isRegionLocked && addForm.region === '__NEW__'"
                                       placeholder="Type new region (e.g. Region IV-A, NCR, BARMM)"
                                       class="w-full px-3 py-2 border border-royal-300 bg-blue-50/40 rounded-lg font-semibold focus:bg-white focus:outline-none focus:ring-2 focus:ring-royal-500">
                                <p class="text-[10px] text-royal-700 mt-1 font-medium">
                                    Automatically registers this region in the active project &amp; creates its Regional Group Chat channel.
                                </p>
                            </div>
                        </div>

                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Division *</label>
                            <input type="text" x-model="addForm.division" list="addDivisionPresets" required
                                   placeholder="e.g. South Cotabato / Cebu Province"
                                   class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500">
                            <datalist id="addDivisionPresets">
                                <template x-for="div in divisions" :key="div">
                                    <option :value="div"></option>
                                </template>
                            </datalist>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Municipality / City *</label>
                            <input type="text" x-model="addForm.municipality" required
                                   placeholder="e.g. Koronadal City"
                                   class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Barangay</label>
                            <input type="text" x-model="addForm.barangay"
                                   placeholder="e.g. Poblacion (default if blank)"
                                   class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500">
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Complete Address</label>
                        <input type="text" x-model="addForm.complete_address"
                               placeholder="Street / Sitio, Barangay, Municipality, Province (auto-built if left blank)"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500">
                    </div>
                </div>

                <!-- Section 3: GPS Coordinates & Interactive Map Pin-Drop -->
                <div class="space-y-2.5 p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="text-[11px] font-black text-slate-800 flex items-center gap-1.5">
                                <i data-lucide="map-pin" class="w-3.5 h-3.5 text-royal-600"></i>
                                <span>GPS Coordinates &amp; Interactive Pin-Drop (Optional)</span>
                            </div>
                            <p class="text-[10px] text-slate-500">
                                Enter coordinates or click on the map to pin the exact school gate. Custom pins are automatically marked <strong>GPS Verified</strong>.
                            </p>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <button type="button" x-show="addForm.latitude !== '' || addForm.longitude !== ''" x-cloak
                                    @click="clearAddMapPin()"
                                    class="px-2.5 py-1.5 bg-white hover:bg-slate-100 text-slate-600 border border-slate-300 rounded-lg text-[11px] font-bold transition">
                                Clear Pin
                            </button>
                            <button type="button" @click="toggleAddMapPicker()"
                                    class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-[11px] font-bold transition border"
                                    :class="showMapPicker ? 'bg-royal-600 text-white border-royal-600' : 'bg-white hover:bg-royal-50 text-royal-700 border-royal-300'">
                                <i data-lucide="map" class="w-3.5 h-3.5"></i>
                                <span x-text="showMapPicker ? 'Hide Map Picker' : 'Pick on Map (Pin-Drop)'"></span>
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Latitude</label>
                            <input type="number" step="any" min="-90" max="90" x-model="addForm.latitude"
                                   @change="syncMapFromCoords()"
                                   placeholder="e.g. 10.315700"
                                   class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-royal-500">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Longitude</label>
                            <input type="number" step="any" min="-180" max="180" x-model="addForm.longitude"
                                   @change="syncMapFromCoords()"
                                   placeholder="e.g. 123.885400"
                                   class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-royal-500">
                        </div>
                    </div>

                    <div x-show="addForm.latitude !== '' && addForm.longitude !== ''" x-cloak
                         class="text-[10px] font-bold text-emerald-700 flex flex-wrap items-center gap-2">
                        <span>✓ Custom GPS coordinates set (<span x-text="addForm.latitude"></span>, <span x-text="addForm.longitude"></span>) &mdash; will be saved with Verified GPS Pin</span>
                        <span x-show="addPinWeather" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border font-bold"
                              :class="addPinWeather?.advisory?.active ? 'bg-rose-50 border-rose-300 text-rose-800' : 'bg-sky-50 border-sky-200 text-sky-900'">
                            <span x-text="addPinWeather?.current?.icon || '🌤️'"></span>
                            <span x-text="(addPinWeather?.current?.temperature_c ?? '--') + '°C • ' + (addPinWeather?.current?.short_label || '') + ' • Rain ' + (addPinWeather?.current?.rain_probability ?? 0) + '%'"></span>
                            <span x-show="addPinWeather?.advisory?.active" class="text-rose-700 font-black" x-text="'⚠ ' + (addPinWeather?.advisory?.title || '')"></span>
                        </span>
                    </div>

                    <div x-show="showMapPicker" x-cloak class="space-y-1.5 pt-1">
                        <div id="addSchoolPinMap" class="w-full h-56 rounded-xl border border-slate-300 shadow-inner z-0"></div>
                        <p class="text-[10px] text-slate-500">
                            Click anywhere on the map to drop a pin, or drag the marker to fine-tune the school's exact coordinates.
                        </p>
                    </div>
                </div>

                <!-- Section 4: School Contact & Logistics Allocation -->
                <div class="space-y-3">
                    <div class="text-[10px] font-black uppercase tracking-wider text-royal-700 border-b border-slate-100 pb-1">
                        3. Contact Person &amp; Delivery Allocation
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Contact Person / Receiver (Principal / Custodian)</label>
                            <input type="text" x-model="addForm.contact_person"
                                   placeholder="e.g. Maria Clara Santos"
                                   class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Mobile Number</label>
                            <input type="text" x-model="addForm.contact_number"
                                   placeholder="e.g. 0917-123-4567"
                                   class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-royal-500">
                        </div>
                    </div>

                    <div x-show="crossContractPrefillNotice" x-cloak
                         class="px-3 py-1.5 rounded-lg bg-blue-50 border border-blue-200 text-royal-800 text-[11px] font-bold"
                         x-text="crossContractPrefillNotice"></div>

                    <label class="flex items-center gap-2 p-2.5 rounded-lg bg-slate-50 border border-slate-200 cursor-pointer hover:bg-blue-50/40 transition">
                        <input type="checkbox" x-model="addForm.sync_contact_across_contracts"
                               class="w-4 h-4 rounded text-royal-600 border-slate-300 focus:ring-royal-500">
                        <span class="text-[11px] font-bold text-slate-700">
                            Sync contact person &amp; phone across all contracts sharing this DepEd School ID
                        </span>
                    </label>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="sm:col-span-2">
                            <label class="block font-bold text-slate-700 mb-1">Assigned Lots / Packages</label>
                            <input type="text" x-model="addForm.assigned_lots"
                                   placeholder="e.g. LOT 2, LOT 9 (or LOT 2: 5, LOT 9: 3)"
                                   class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-royal-500">
                            <div x-show="projectLotKeys.length > 0" class="flex flex-wrap items-center gap-1 mt-1.5">
                                <span class="text-[10px] text-slate-400 mr-1">Quick add:</span>
                                <template x-for="lk in projectLotKeys" :key="lk">
                                    <button type="button" @click="toggleLotChip(lk)"
                                            class="px-2 py-0.5 rounded-md border text-[10px] font-mono font-bold transition"
                                            :class="hasLotChip(lk) ? 'bg-royal-600 text-white border-royal-600' : 'bg-slate-50 hover:bg-royal-50 text-slate-700 border-slate-200'"
                                            x-text="lk"></button>
                                </template>
                            </div>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Total Cartons</label>
                            <input type="number" min="0" step="1" x-model="addForm.total_cartons"
                                   placeholder="0"
                                   class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-royal-500">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Warehouse / Staging Hub</label>
                            <input type="text" x-model="addForm.warehouse" list="addWarehousePresets"
                                   placeholder="e.g. Cebu Hub, Davao, Manila Hub"
                                   class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500">
                            <datalist id="addWarehousePresets">
                                <template x-for="wh in warehouseOptions" :key="wh">
                                    <option :value="wh"></option>
                                </template>
                            </datalist>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Initial Delivery Status</label>
                            <select x-model="addForm.delivery_status"
                                    class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-royal-500">
                                <option value="Pending">Pending</option>
                                <option value="In-Transit">In-Transit</option>
                                <option value="Done">Done</option>
                                <option value="Rejected">Rejected</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Modal Footer Actions -->
                <div class="pt-3 border-t border-slate-200 flex items-center justify-end gap-2">
                    <button type="button" @click="closeAddModal()"
                            class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg font-bold transition">
                        Cancel
                    </button>
                    <button type="submit" :disabled="savingSchool || (!editingSchoolId && (schoolIdChecking || Boolean(schoolIdDuplicate) || !/^\d{6}$/.test(addForm.school_id)))"
                            class="flex items-center gap-1.5 px-5 py-2 bg-royal-600 hover:bg-royal-700 disabled:opacity-50 disabled:cursor-not-allowed text-white rounded-lg font-bold transition shadow-xs">
                        <i data-lucide="check-circle-2" class="w-4 h-4"></i>
                        <span x-text="savingSchool ? 'Saving...' : (editingSchoolId ? 'Update School' : 'Save School')"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: SCHOOL DETAIL / PIN-DROP & LIVE WEATHER INSPECTOR -->
    <div x-show="inspectModalOpen" x-cloak @keydown.escape.window="if (inspectModalOpen) closeInspectModal()"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
        <div @click.away="closeInspectModal()"
             class="w-full max-w-3xl max-h-[90vh] bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden flex flex-col">
            <!-- Header -->
            <div class="px-6 py-4 bg-royal-sidebar text-white flex items-center justify-between flex-shrink-0">
                <div class="min-w-0 pr-4">
                    <div class="flex items-center gap-2">
                        <span class="px-2 py-0.5 bg-blue-500/30 border border-blue-400/40 rounded font-mono text-[10px] font-black"
                              x-text="inspectSchool?.school_id || ''"></span>
                        <span x-show="inspectSchool?.pin_verified"
                              class="px-1.5 py-0.5 bg-emerald-500/25 border border-emerald-400/40 text-emerald-200 rounded text-[10px] font-bold">✓ GPS Verified</span>
                    </div>
                    <h3 class="text-sm font-black mt-1 truncate" x-text="inspectSchool?.school_name || 'School Inspector'"></h3>
                    <p class="text-[11px] text-blue-200 truncate"
                       x-text="(inspectSchool?.municipality || '') + ', ' + (inspectSchool?.division || '') + ' • ' + (inspectSchool?.region || '')"></p>
                </div>
                <button type="button" @click="closeInspectModal()" class="text-blue-200 hover:text-white text-xl leading-none px-1">&times;</button>
            </div>

            <!-- Body -->
            <div class="flex-1 overflow-y-auto p-6 space-y-4 text-xs">
                <!-- Live Open-Meteo Destination Weather Card -->
                <div class="rounded-xl border p-4 space-y-2.5 transition"
                     :class="inspectWeather?.advisory?.active
                        ? 'bg-rose-50 border-rose-300 text-rose-950'
                        : (inspectWeather?.advisory?.level === 'caution'
                            ? 'bg-amber-50/80 border-amber-300 text-amber-950'
                            : 'bg-sky-50/80 border-sky-200 text-slate-800')">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2.5">
                            <span class="text-2xl leading-none" x-text="inspectWeather?.current?.icon || '🌤️'"></span>
                            <div>
                                <div class="text-[10px] font-black uppercase tracking-wider text-slate-500">
                                    Destination Weather Forecast (Open-Meteo • Asia/Manila)
                                </div>
                                <div class="text-sm font-black text-slate-900 mt-0.5">
                                    <span x-show="inspectWeatherLoading && !inspectWeather">Loading live forecast...</span>
                                    <span x-show="inspectWeather"
                                          x-text="(inspectWeather?.current?.temperature_c ?? '--') + '°C — ' + (inspectWeather?.current?.label || '')"></span>
                                    <span x-show="!inspectWeatherLoading && !inspectWeather" class="text-slate-500 font-semibold">Forecast temporarily unavailable</span>
                                </div>
                            </div>
                        </div>
                        <div x-show="inspectWeather" class="flex flex-wrap items-center gap-2 text-[11px] font-bold">
                            <span class="px-2 py-1 rounded-lg bg-white/90 border border-slate-200 text-royal-800">
                                💧 Rain: <span x-text="(inspectWeather?.current?.rain_probability ?? 0) + '%'"></span>
                                <span class="text-slate-500 font-normal" x-text="'(24h peak ' + (inspectWeather?.forecast_24h?.max_rain_probability ?? 0) + '%)'"></span>
                            </span>
                            <span class="px-2 py-1 rounded-lg bg-white/90 border border-slate-200 text-slate-700">
                                💨 Wind: <span x-text="(inspectWeather?.current?.wind_speed_kmh ?? 0) + ' km/h'"></span>
                            </span>
                            <span class="px-2 py-1 rounded-lg bg-white/90 border border-slate-200 text-slate-700">
                                🌧️ Precip: <span x-text="(inspectWeather?.current?.precipitation_mm ?? 0) + ' mm'"></span>
                            </span>
                        </div>
                    </div>

                    <div x-show="inspectWeather?.advisory?.active || inspectWeather?.advisory?.level === 'caution'" x-cloak
                         class="px-3 py-2 rounded-lg text-[11px] font-black flex items-center gap-2"
                         :class="inspectWeather?.advisory?.active ? 'bg-rose-600 text-white' : 'bg-amber-200/80 text-amber-950'">
                        <span x-text="inspectWeather?.advisory?.active ? '⚠️' : '🌧️'"></span>
                        <span x-text="inspectWeather?.advisory?.title + (inspectWeather?.advisory?.reasons?.length ? ' — ' + inspectWeather.advisory.reasons.join(', ') : '')"></span>
                    </div>

                    <!-- Next Hours Mini Forecast Strip -->
                    <div x-show="inspectWeather?.forecast_24h?.next_hours?.length > 0" class="flex gap-1.5 overflow-x-auto pt-1">
                        <template x-for="h in (inspectWeather?.forecast_24h?.next_hours || [])" :key="h.time">
                            <div class="px-2.5 py-1.5 rounded-lg bg-white/85 border border-slate-200/90 text-center flex-shrink-0 min-w-[74px]">
                                <div class="text-[9px] font-bold text-slate-500" x-text="h.hour_label"></div>
                                <div class="text-sm my-0.5" x-text="h.icon"></div>
                                <div class="text-[10px] font-mono font-black text-royal-700" x-text="h.precipitation_probability + '%'"></div>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- School Details Summary Grid -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-slate-50 p-3.5 rounded-xl border border-slate-200">
                    <div>
                        <div class="text-[10px] font-bold uppercase text-slate-400">Complete Address</div>
                        <div class="font-semibold text-slate-800 mt-0.5" x-text="inspectSchool?.complete_address || ((inspectSchool?.barangay || 'Poblacion') + ', ' + (inspectSchool?.municipality || '') + ', ' + (inspectSchool?.division || ''))"></div>
                    </div>
                    <div>
                        <div class="text-[10px] font-bold uppercase text-slate-400">Contact / Receiver</div>
                        <div class="font-semibold text-slate-800 mt-0.5" x-text="(inspectSchool?.received_by || inspectSchool?.contact_person || '—') + ' • ' + (inspectSchool?.received_contact || inspectSchool?.contact_number || '—')"></div>
                    </div>
                    <div>
                        <div class="text-[10px] font-bold uppercase text-slate-400">Assigned Lots &amp; Cartons</div>
                        <div class="font-bold text-amber-800 mt-0.5" x-text="(inspectSchool?.assigned_lots_label || inspectSchool?.lot_no || 'NO LOTS ASSIGNED') + ' (' + (inspectSchool?.total_cartons || 0) + ' ctns)'"></div>
                    </div>
                    <div>
                        <div class="text-[10px] font-bold uppercase text-slate-400">Warehouse &amp; Status</div>
                        <div class="font-semibold text-slate-800 mt-0.5" x-text="(inspectSchool?.warehouse || 'Cebu Hub') + ' • ' + normalizeStatus(inspectSchool?.delivery_status)"></div>
                    </div>
                </div>

                <!-- Reported Weather / Field Delays for this School -->
                <div x-show="inspectDelays.length > 0" x-cloak
                     class="rounded-xl border border-amber-300 bg-amber-50/70 p-3.5 space-y-2">
                    <div class="flex items-center justify-between">
                        <div class="text-[11px] font-black uppercase tracking-wider text-amber-950 flex items-center gap-1.5">
                            <span>⚠️</span>
                            <span>Reported Weather / Field Delays (<span x-text="inspectDelays.length"></span>)</span>
                        </div>
                    </div>
                    <div class="space-y-1.5">
                        <template x-for="dl in inspectDelays" :key="dl.id">
                            <div class="p-2.5 rounded-lg bg-white border flex flex-col sm:flex-row sm:items-center justify-between gap-1.5"
                                 :class="dl.status === 'Resolved' ? 'border-emerald-200 bg-emerald-50/40' : 'border-amber-200'">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="px-1.5 py-0.5 rounded font-black text-[10px]"
                                              :class="dl.status === 'Resolved' ? 'bg-emerald-100 text-emerald-900' : 'bg-rose-100 text-rose-900'"
                                              x-text="(dl.icon || '⚠️') + ' ' + dl.category"></span>
                                        <span x-show="dl.status === 'Resolved'"
                                              class="px-1.5 py-0.5 rounded bg-emerald-600 text-white font-black text-[9px] uppercase">✓ Issue Resolved</span>
                                        <span class="text-[11px] font-bold text-slate-700"
                                              x-text="(dl.driver_name || 'Field Driver') + (dl.truck_plate ? ' • ' + dl.truck_plate : '')"></span>
                                    </div>
                                    <p x-show="dl.notes" class="text-[11px] text-slate-600 mt-0.5" x-text="dl.notes"></p>
                                    <p x-show="dl.status === 'Resolved'" class="text-[10px] text-emerald-800 font-semibold mt-0.5"
                                       x-text="'Resolved' + (dl.resolved_by_name ? ' by ' + dl.resolved_by_name : '') + (dl.resolved_at ? ' • ' + dl.resolved_at.slice(0, 16).replace('T', ' ') : '') + (dl.resolution_notes ? ' — ' + dl.resolution_notes : '')"></p>
                                </div>
                                <div class="text-[10px] font-mono text-slate-500 flex-shrink-0 sm:text-right">
                                    <div x-text="(dl.reported_at || '').slice(0, 16).replace('T', ' ')"></div>
                                    <div x-show="dl.latitude !== null && dl.longitude !== null"
                                         x-text="Number(dl.latitude).toFixed(4) + ', ' + Number(dl.longitude).toFixed(4)"></div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Interactive Pin-Drop Map Inspector -->
                <div class="space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="font-black text-slate-800 flex items-center gap-1.5">
                            <i data-lucide="map-pin" class="w-4 h-4 text-royal-600"></i>
                            <span>School GPS Pin-Drop Inspector</span>
                        </div>
                        <span class="font-mono text-[11px] font-bold text-royal-700"
                              x-text="inspectLat !== null ? (Number(inspectLat).toFixed(6) + ', ' + Number(inspectLng).toFixed(6)) : ''"></span>
                    </div>
                    <div id="inspectSchoolPinMap" class="w-full h-56 rounded-xl border border-slate-300 shadow-inner z-0"></div>
                    <p class="text-[10px] text-slate-500">
                        Click on the map or drag the marker to adjust the school pin — destination weather updates automatically for the pinned coordinates.
                    </p>
                </div>
            </div>

            <!-- Footer -->
            <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs flex-shrink-0">
                <div class="flex flex-wrap items-center gap-3">
                    <a :href="'/routes?pin_school=' + encodeURIComponent(inspectSchool?.school_id || '')"
                       class="text-royal-700 hover:underline font-bold">
                        Open in Route Planner &rarr;
                    </a>
                    <button type="button" @click="openExternalMap(inspectLat ?? inspectSchool?.latitude, inspectLng ?? inspectSchool?.longitude, inspectSchool?.school_name)"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-sky-50 hover:bg-sky-100 text-sky-800 border border-sky-200 rounded-lg font-bold transition">
                        <i data-lucide="navigation" class="w-3.5 h-3.5"></i>
                        <span>One-Tap Navigate (Maps)</span>
                    </button>
                </div>
                <div class="flex items-center gap-2">
                    <button x-show="canAddSchool" type="button" @click.stop="const sc = inspectSchool; closeInspectModal(); if (sc) openEditModal(sc);"
                            class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-bold transition shadow-xs">
                        Edit School Details
                    </button>
                    <button type="button" @click="closeInspectModal()"
                            class="px-4 py-2 bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 rounded-lg font-bold transition">
                        Close
                    </button>
                    <button x-show="canAddSchool" type="button" @click="saveInspectPin()" :disabled="savingInspectPin"
                            class="px-4 py-2 bg-royal-600 hover:bg-royal-700 disabled:opacity-50 text-white rounded-lg font-bold transition shadow-xs">
                        <span x-text="savingInspectPin ? 'Saving Pin...' : 'Save Pin Coordinates'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

</div>

<script>
function schoolsDirectory() {
    return {
        authUser: window.__GKE_USER__ || null,
        activeProject: window.__GKE_PROJECT__ || null,
        schools: [],
        regions: [],
        divisions: [],
        warehouses: [],
        total: 0,
        page: 1,
        limit: 50,
        search: '',
        selectedRegion: 'All Regions',
        selectedDivision: '',
        selectedStatus: '',
        selectedAuthFilter: '',
        isRegionLocked: false,
        loading: false,
        uploading: false,
        toast: '',

        // Add / Edit School Modal State
        addModalOpen: false,
        editingSchoolId: null,
        savingSchool: false,
        addError: '',
        schoolIdDuplicate: null,
        schoolIdChecking: false,
        schoolIdCheckSeq: 0,
        lastCheckedSchoolId: '',
        crossContractPrefillNotice: '',
        showMapPicker: false,
        addMap: null,
        addMapMarker: null,
        addPinWeather: null,

        // School Detail / Pin-Drop & Live Weather Inspector Modal State
        inspectModalOpen: false,
        inspectSchool: null,
        inspectLat: null,
        inspectLng: null,
        inspectMap: null,
        inspectMarker: null,
        inspectWeather: null,
        inspectWeatherLoading: false,
        inspectDelays: [],
        savingInspectPin: false,
        weatherByCoord: {},
        addForm: {
            school_id: '',
            school_name: '',
            region: '',
            new_region: '',
            division: '',
            municipality: '',
            barangay: '',
            complete_address: '',
            latitude: '',
            longitude: '',
            contact_person: '',
            contact_number: '',
            assigned_lots: '',
            total_cartons: 0,
            warehouse: 'Cebu Hub',
            delivery_status: 'Pending',
            sync_contact_across_contracts: true
        },

        get canAddSchool() {
            const role = this.authUser?.role || '';
            return ['Super Admin', 'Region Coordinator', 'Warehouse Supervisor'].includes(role);
        },

        get projectLotKeys() {
            const schema = Array.isArray(this.activeProject?.lot_schema) ? this.activeProject.lot_schema : [];
            return schema.map(d => d?.key || d?.label).filter(Boolean);
        },

        get warehouseOptions() {
            const defaults = ['Cebu Hub', 'Cebu', 'Davao', 'Manila Hub', 'Iloilo Hub', 'Cagayan de Oro Hub'];
            return [...new Set([...(this.warehouses || []), ...defaults])];
        },

        normalizeStatus(st) {
            const s = String(st || 'Pending').toLowerCase();
            if (s === 'done' || s === 'delivered' || s === 'completed') return 'Done';
            if (s === 'in-transit') return 'In-Transit';
            if (s === 'rejected') return 'Rejected';
            return 'Pending';
        },
        formatDateTimeDisplay(val) {
            if (!val) return '';
            const raw = String(val).trim();
            if (!raw) return '';
            const d = new Date(raw);
            if (Number.isNaN(d.getTime())) return raw;
            if (/^\d{4}-\d{2}-\d{2}$/.test(raw) || raw.endsWith('T00:00:00.000Z')) {
                return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
            }
            return d.toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' });
        },
        formatShortDateDisplay(val) {
            if (!val) return 'Received';
            const d = new Date(String(val).trim());
            if (Number.isNaN(d.getTime())) return String(val).slice(0, 10);
            return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
        },

        async init() {
            const urlP = new URLSearchParams(window.location.search);
            if (urlP.get('q')) this.search = urlP.get('q');
            if (urlP.get('region')) this.selectedRegion = urlP.get('region');
            if (urlP.get('division')) this.selectedDivision = urlP.get('division');

            if (this.authUser && this.authUser.role === 'Region Coordinator' && this.authUser.assigned_region && this.authUser.assigned_region !== 'All Regions') {
                this.isRegionLocked = true;
                this.selectedRegion = this.authUser.assigned_region;
            }
            await this.loadSchools();
            this.$nextTick(() => lucide.createIcons());
        },
        async loadSchools() {
            this.loading = true;
            try {
                const p = new URLSearchParams({
                    page: this.page,
                    limit: this.limit,
                    q: this.search,
                    region: this.selectedRegion,
                    division: this.selectedDivision,
                    status: this.selectedStatus,
                    auth_filter: this.selectedAuthFilter
                });
                const res = await fetch('/api/v1/schools?' + p.toString(), { cache: 'no-store' });
                if (res.ok) {
                    const data = await res.json();
                    if (data.project) this.activeProject = data.project;
                    this.schools = data.schools || [];
                    this.total = data.total || 0;
                    this.regions = data.regions || [];
                    this.divisions = data.divisions || [];
                    this.warehouses = data.warehouses || [];
                }
            } finally {
                this.loading = false;
            }
        },
        openAddModal() {
            this.editingSchoolId = null;
            this.addError = '';
            this.schoolIdDuplicate = null;
            this.schoolIdChecking = false;
            this.lastCheckedSchoolId = '';
            this.crossContractPrefillNotice = '';
            const defaultRegion = this.isRegionLocked
                ? this.authUser.assigned_region
                : (this.selectedRegion && this.selectedRegion !== 'All Regions' && this.selectedRegion !== 'NATIONWIDE'
                    ? this.selectedRegion
                    : (this.regions.length > 0 ? this.regions[0] : '__NEW__'));
            const defaultWarehouse = (this.warehouses && this.warehouses.length > 0) ? this.warehouses[0] : 'Cebu Hub';
            this.addForm = {
                school_id: '',
                school_name: '',
                region: defaultRegion,
                new_region: '',
                division: this.selectedDivision || '',
                municipality: '',
                barangay: '',
                complete_address: '',
                latitude: '',
                longitude: '',
                contact_person: '',
                contact_number: '',
                assigned_lots: '',
                total_cartons: 0,
                warehouse: defaultWarehouse,
                delivery_status: 'Pending',
                sync_contact_across_contracts: true
            };
            this.showMapPicker = false;
            this.addPinWeather = null;
            this.destroyAddMap();
            this.addModalOpen = true;
            this.$nextTick(() => lucide.createIcons());
        },
        openEditModal(school) {
            this.editingSchoolId = Number(school.id);
            this.addError = '';
            this.schoolIdDuplicate = null;
            this.schoolIdChecking = false;
            this.lastCheckedSchoolId = String(school.school_id || '');
            this.crossContractPrefillNotice = '';
            const allocEntries = Object.entries(school.lot_allocations || {});
            const lotsText = allocEntries.length > 0
                ? allocEntries.map(([k, v]) => `${k}: ${v}`).join(', ')
                : ((school.assigned_lots_label && school.assigned_lots_label !== 'NO LOTS ASSIGNED') ? school.assigned_lots_label : '');
            const currentRegion = String(school.region || '');
            const inRegionsList = this.regions.includes(currentRegion);
            this.addForm = {
                school_id: String(school.school_id || ''),
                school_name: String(school.school_name || ''),
                region: this.isRegionLocked ? this.authUser.assigned_region : (inRegionsList ? currentRegion : '__NEW__'),
                new_region: (!this.isRegionLocked && !inRegionsList) ? currentRegion : '',
                division: String(school.division || ''),
                municipality: String(school.municipality || ''),
                barangay: String(school.barangay || 'Poblacion'),
                complete_address: String(school.complete_address || ''),
                latitude: school.latitude !== undefined && school.latitude !== null ? String(school.latitude) : '',
                longitude: school.longitude !== undefined && school.longitude !== null ? String(school.longitude) : '',
                contact_person: String(school.contact_person || school.received_by || ''),
                contact_number: String(school.contact_number || school.received_contact || ''),
                assigned_lots: lotsText,
                total_cartons: Number(school.total_cartons || 0),
                warehouse: String(school.warehouse || 'Cebu Hub'),
                delivery_status: this.normalizeStatus(school.delivery_status),
                sync_contact_across_contracts: true
            };
            this.showMapPicker = false;
            this.addPinWeather = null;
            this.destroyAddMap();
            this.addModalOpen = true;
            this.$nextTick(() => lucide.createIcons());
        },
        closeAddModal() {
            this.addModalOpen = false;
            this.editingSchoolId = null;
            this.showMapPicker = false;
            this.addPinWeather = null;
            this.schoolIdDuplicate = null;
            this.schoolIdChecking = false;
            this.lastCheckedSchoolId = '';
            this.crossContractPrefillNotice = '';
            this.destroyAddMap();
        },
        async onSchoolIdInput() {
            if (this.editingSchoolId) return;
            const clean = String(this.addForm.school_id || '').replace(/\D/g, '').slice(0, 6);
            if (clean !== this.addForm.school_id) {
                this.addForm.school_id = clean;
            }
            if (!/^\d{6}$/.test(clean)) {
                this.schoolIdCheckSeq++;
                this.schoolIdDuplicate = null;
                this.schoolIdChecking = false;
                this.lastCheckedSchoolId = '';
                this.crossContractPrefillNotice = '';
                return;
            }
            if (clean === this.lastCheckedSchoolId) return;
            this.lastCheckedSchoolId = clean;

            // Instant client-side check against loaded page first
            const localMatch = (this.schools || []).find(s => String(s.school_id) === clean);
            if (localMatch) {
                this.schoolIdDuplicate = { school_id: localMatch.school_id, school_name: localMatch.school_name };
                this.schoolIdChecking = false;
                this.crossContractPrefillNotice = '';
                return;
            }

            // Live lookup against active project + cross-contract contact prefill via GET /api/v1/schools/check-id
            const seq = ++this.schoolIdCheckSeq;
            this.schoolIdDuplicate = null;
            this.crossContractPrefillNotice = '';
            this.schoolIdChecking = true;
            try {
                const res = await fetch('/api/v1/schools/check-id?school_id=' + encodeURIComponent(clean));
                if (seq !== this.schoolIdCheckSeq) return;
                if (res.ok) {
                    const data = await res.json();
                    this.schoolIdDuplicate = data.exists && data.school ? data.school : null;
                    if (!data.exists && data.cross_contract_contact) {
                        const cc = data.cross_contract_contact;
                        let filled = false;
                        if (!String(this.addForm.contact_person || '').trim() && cc.contact_person) {
                            this.addForm.contact_person = cc.contact_person;
                            filled = true;
                        }
                        if (!String(this.addForm.contact_number || '').trim() && cc.contact_number) {
                            this.addForm.contact_number = cc.contact_number;
                            filled = true;
                        }
                        if (filled) {
                            this.crossContractPrefillNotice = `✓ Auto-filled contact person/phone from ${cc.project_code || cc.project_name || 'another contract'} (DepEd School ID ${clean}).`;
                        }
                    }
                }
            } catch (_) {
                if (seq === this.schoolIdCheckSeq) this.schoolIdDuplicate = null;
            } finally {
                if (seq === this.schoolIdCheckSeq) this.schoolIdChecking = false;
            }
        },
        async fetchWeatherForCoord(lat, lng) {
            const la = Number(lat), ln = Number(lng);
            if (!Number.isFinite(la) || !Number.isFinite(ln)) return null;
            const k = `${la.toFixed(2)},${ln.toFixed(2)}`;
            if (this.weatherByCoord[k]) return this.weatherByCoord[k];
            try {
                const res = await fetch(`/api/v1/weather?lat=${encodeURIComponent(la)}&lng=${encodeURIComponent(ln)}`);
                if (res.ok) {
                    const data = await res.json();
                    this.weatherByCoord = { ...this.weatherByCoord, [k]: data };
                    return data;
                }
            } catch (_) {}
            return null;
        },
        openInspectModal(school) {
            this.inspectSchool = school;
            this.inspectLat = Number(school.latitude || 10.3157);
            this.inspectLng = Number(school.longitude || 123.8854);
            this.inspectWeather = null;
            this.inspectDelays = school.latest_delay ? [school.latest_delay] : [];
            this.inspectModalOpen = true;
            this.destroyInspectMap();
            this.loadInspectWeather(this.inspectLat, this.inspectLng);
            this.loadInspectDelays(school.id);
            this.$nextTick(() => {
                lucide.createIcons();
                this.initInspectMap();
                setTimeout(() => { if (this.inspectMap) this.inspectMap.invalidateSize(); }, 130);
            });
        },
        async loadInspectDelays(schoolDbId) {
            if (!schoolDbId) return;
            try {
                const res = await fetch(`/api/v1/field-delays?school_id=${encodeURIComponent(schoolDbId)}&limit=10`);
                if (res.ok) {
                    const data = await res.json();
                    this.inspectDelays = data.delays || [];
                }
            } catch (_) {}
        },
        closeInspectModal() {
            this.inspectModalOpen = false;
            this.inspectSchool = null;
            this.inspectWeather = null;
            this.inspectDelays = [];
            this.destroyInspectMap();
        },
        destroyInspectMap() {
            if (this.inspectMap) {
                try { this.inspectMap.remove(); } catch (_) {}
                this.inspectMap = null;
                this.inspectMarker = null;
            }
        },
        async loadInspectWeather(lat, lng) {
            this.inspectWeatherLoading = true;
            try {
                this.inspectWeather = await this.fetchWeatherForCoord(lat, lng);
            } finally {
                this.inspectWeatherLoading = false;
            }
        },
        initInspectMap() {
            if (typeof L === 'undefined') return;
            const container = document.getElementById('inspectSchoolPinMap');
            if (!container) return;
            const lat = Number(this.inspectLat || 10.3157);
            const lng = Number(this.inspectLng || 123.8854);
            this.inspectMap = L.map(container).setView([lat, lng], 14);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; OpenStreetMap contributors',
                maxZoom: 19
            }).addTo(this.inspectMap);
            this.inspectMarker = L.marker([lat, lng], { draggable: this.canAddSchool }).addTo(this.inspectMap);
            this.inspectMarker.bindPopup(`<b>${this.inspectSchool?.school_name || ''}</b><br>ID: ${this.inspectSchool?.school_id || ''}`).openPopup();
            if (this.canAddSchool) {
                this.inspectMap.on('click', (e) => this.updateInspectPin(e.latlng.lat, e.latlng.lng));
                this.inspectMarker.on('dragend', (ev) => {
                    const p = ev.target.getLatLng();
                    this.updateInspectPin(p.lat, p.lng);
                });
            }
        },
        updateInspectPin(lat, lng) {
            this.inspectLat = Number(Number(lat).toFixed(6));
            this.inspectLng = Number(Number(lng).toFixed(6));
            if (this.inspectMarker) this.inspectMarker.setLatLng([this.inspectLat, this.inspectLng]);
            this.loadInspectWeather(this.inspectLat, this.inspectLng);
        },
        openExternalMap(lat, lng, label) {
            const latNum = Number(lat);
            const lngNum = Number(lng);
            if (!Number.isFinite(latNum) || !Number.isFinite(lngNum)) return;
            const name = String(label || 'DepEd School').trim();
            const osmFallbackUrl = `https://www.openstreetmap.org/directions?engine=fossgis_osrm_car&route=%3B${latNum}%2C${lngNum}`;
            const ua = navigator.userAgent || '';
            if (/Android/i.test(ua)) {
                window.location.href = `geo:${latNum},${lngNum}?q=${latNum},${lngNum}(${encodeURIComponent(name)})`;
                setTimeout(() => {
                    if (!document.hidden) window.open(osmFallbackUrl, '_blank', 'noopener,noreferrer');
                }, 800);
                return;
            }
            if (/iPhone|iPad|iPod/i.test(ua)) {
                window.open(`https://maps.apple.com/?daddr=${latNum},${lngNum}&q=${encodeURIComponent(name)}`, '_blank', 'noopener,noreferrer');
                return;
            }
            window.open(osmFallbackUrl, '_blank', 'noopener,noreferrer');
        },
        async saveInspectPin() {
            if (!this.inspectSchool || this.inspectLat === null || this.inspectLng === null) return;
            this.savingInspectPin = true;
            try {
                const res = await fetch(`/api/v1/schools/${this.inspectSchool.id}/coordinates`, {
                    method: 'PATCH',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ latitude: this.inspectLat, longitude: this.inspectLng })
                });
                const data = await res.json();
                if (!res.ok) { window.gkeNotify?.(data.error || 'Failed to save coordinates.', 'error'); return; }
                this.inspectSchool.latitude = this.inspectLat;
                this.inspectSchool.longitude = this.inspectLng;
                this.inspectSchool.pin_verified = 1;
                this.toast = `Saved GPS pin (${this.inspectLat.toFixed(6)}, ${this.inspectLng.toFixed(6)}) for ${this.inspectSchool.school_name}.`;
                setTimeout(() => this.toast = '', 4500);
            } finally {
                this.savingInspectPin = false;
            }
        },
        destroyAddMap() {
            if (this.addMap) {
                try { this.addMap.remove(); } catch (_) {}
                this.addMap = null;
                this.addMapMarker = null;
            }
        },
        toggleAddMapPicker() {
            this.showMapPicker = !this.showMapPicker;
            if (this.showMapPicker) {
                this.$nextTick(() => {
                    this.initAddMap();
                    setTimeout(() => { if (this.addMap) this.addMap.invalidateSize(); }, 120);
                });
            }
        },
        initAddMap() {
            if (typeof L === 'undefined') return;
            const container = document.getElementById('addSchoolPinMap');
            if (!container) return;

            const hasCoords = this.addForm.latitude !== '' && this.addForm.longitude !== ''
                && Number.isFinite(Number(this.addForm.latitude)) && Number.isFinite(Number(this.addForm.longitude));
            const initLat = hasCoords ? Number(this.addForm.latitude) : 10.3157;
            const initLng = hasCoords ? Number(this.addForm.longitude) : 123.8854;
            const initZoom = hasCoords ? 14 : 6;

            if (!this.addMap) {
                this.addMap = L.map(container).setView([initLat, initLng], initZoom);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    attribution: '&copy; OpenStreetMap contributors',
                    maxZoom: 19
                }).addTo(this.addMap);

                this.addMap.on('click', (e) => {
                    this.setAddMapPin(e.latlng.lat, e.latlng.lng, false);
                });
            } else {
                this.addMap.setView([initLat, initLng], initZoom);
            }

            if (hasCoords) {
                this.setAddMapPin(initLat, initLng, false);
            }
        },
        setAddMapPin(lat, lng, pan = true) {
            const fixedLat = Number(lat).toFixed(6);
            const fixedLng = Number(lng).toFixed(6);
            this.addForm.latitude = fixedLat;
            this.addForm.longitude = fixedLng;
            this.fetchWeatherForCoord(fixedLat, fixedLng).then(w => { if (w) this.addPinWeather = w; });

            if (!this.addMap) return;
            if (!this.addMapMarker) {
                this.addMapMarker = L.marker([Number(fixedLat), Number(fixedLng)], { draggable: true }).addTo(this.addMap);
                this.addMapMarker.on('dragend', (ev) => {
                    const pos = ev.target.getLatLng();
                    this.addForm.latitude = Number(pos.lat).toFixed(6);
                    this.addForm.longitude = Number(pos.lng).toFixed(6);
                    this.fetchWeatherForCoord(pos.lat, pos.lng).then(w => { if (w) this.addPinWeather = w; });
                });
            } else {
                this.addMapMarker.setLatLng([Number(fixedLat), Number(fixedLng)]);
            }
            if (pan) {
                this.addMap.setView([Number(fixedLat), Number(fixedLng)], Math.max(this.addMap.getZoom(), 13));
            }
        },
        syncMapFromCoords() {
            const lat = Number(this.addForm.latitude);
            const lng = Number(this.addForm.longitude);
            if (this.addForm.latitude !== '' && this.addForm.longitude !== '' && Number.isFinite(lat) && Number.isFinite(lng) && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
                if (this.addMap) this.setAddMapPin(lat, lng, true);
                else this.fetchWeatherForCoord(lat, lng).then(w => { if (w) this.addPinWeather = w; });
            }
        },
        clearAddMapPin() {
            this.addForm.latitude = '';
            this.addForm.longitude = '';
            this.addPinWeather = null;
            if (this.addMapMarker && this.addMap) {
                this.addMap.removeLayer(this.addMapMarker);
                this.addMapMarker = null;
            }
        },
        hasLotChip(lotKey) {
            const list = String(this.addForm.assigned_lots || '').split(/[,;&|\n]+/).map(s => s.trim().toUpperCase());
            const target = String(lotKey || '').trim().toUpperCase();
            return list.some(item => item === target || item.startsWith(target + ':') || item.startsWith(target + ' '));
        },
        toggleLotChip(lotKey) {
            const target = String(lotKey || '').trim().toUpperCase();
            const parts = String(this.addForm.assigned_lots || '').split(/[,;&|\n]+/).map(s => s.trim()).filter(Boolean);
            const idx = parts.findIndex(p => {
                const up = p.toUpperCase();
                return up === target || up.startsWith(target + ':') || up.startsWith(target + ' ');
            });
            if (idx >= 0) {
                parts.splice(idx, 1);
            } else {
                parts.push(target);
            }
            this.addForm.assigned_lots = parts.join(', ');
        },
        async submitAddSchool() {
            this.addError = '';
            const sid = String(this.addForm.school_id || '').trim();
            if (!/^\d{6}$/.test(sid)) {
                this.addError = 'DepEd School ID must be exactly 6 numeric digits (e.g., 123456).';
                this.$refs.addFormBody?.scrollTo({ top: 0, behavior: 'smooth' });
                return;
            }
            const resolvedRegion = this.isRegionLocked
                ? this.authUser.assigned_region
                : (this.addForm.region === '__NEW__' ? String(this.addForm.new_region || '').trim() : String(this.addForm.region || '').trim());
            if (!resolvedRegion) {
                this.addError = 'Please select an existing region or enter a new region name.';
                this.$refs.addFormBody?.scrollTo({ top: 0, behavior: 'smooth' });
                return;
            }
            if ((this.addForm.latitude !== '') !== (this.addForm.longitude !== '')) {
                this.addError = 'Please enter both Latitude and Longitude, or clear both to use default coordinates.';
                this.$refs.addFormBody?.scrollTo({ top: 0, behavior: 'smooth' });
                return;
            }

            this.savingSchool = true;
            try {
                const isEdit = Boolean(this.editingSchoolId);
                const payload = {
                    school_id: sid,
                    school_name: String(this.addForm.school_name || '').trim(),
                    region: this.isRegionLocked ? this.authUser.assigned_region : this.addForm.region,
                    new_region: (!this.isRegionLocked && this.addForm.region === '__NEW__') ? String(this.addForm.new_region || '').trim() : '',
                    division: String(this.addForm.division || '').trim(),
                    municipality: String(this.addForm.municipality || '').trim(),
                    barangay: String(this.addForm.barangay || '').trim(),
                    complete_address: String(this.addForm.complete_address || '').trim(),
                    latitude: this.addForm.latitude === '' ? '' : Number(this.addForm.latitude),
                    longitude: this.addForm.longitude === '' ? '' : Number(this.addForm.longitude),
                    contact_person: String(this.addForm.contact_person || '').trim(),
                    contact_number: String(this.addForm.contact_number || '').trim(),
                    assigned_lots: String(this.addForm.assigned_lots || '').trim(),
                    total_cartons: Number(this.addForm.total_cartons || 0),
                    warehouse: String(this.addForm.warehouse || '').trim(),
                    delivery_status: this.addForm.delivery_status || 'Pending',
                    sync_contact_across_contracts: Boolean(this.addForm.sync_contact_across_contracts)
                };

                const url = isEdit ? `/api/v1/schools/${this.editingSchoolId}` : '/api/v1/schools';
                const res = await fetch(url, {
                    method: isEdit ? 'PUT' : 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();
                if (!res.ok) {
                    this.addError = data.error || (isEdit ? 'Failed to update school.' : 'Failed to add school.');
                    this.$refs.addFormBody?.scrollTo({ top: 0, behavior: 'smooth' });
                    return;
                }

                const saved = data.school;
                this.closeAddModal();
                if (!isEdit) this.page = 1;
                if (!this.isRegionLocked && this.selectedRegion !== 'All Regions' && saved?.region && this.selectedRegion !== saved.region) {
                    this.selectedRegion = saved.region;
                    this.selectedDivision = '';
                }
                await this.loadSchools();
                const syncMsg = data.synced_contracts_count > 0 ? ` Contact synced to ${data.synced_contracts_count} other contract(s).` : '';
                const regionMsg = data.region_added ? ` New region "${saved.region}" & its Regional Chat channel were created automatically!` : '';
                this.toast = isEdit
                    ? `Updated ${saved.school_name} (${saved.school_id}).${syncMsg}`
                    : `Added ${saved.school_name} (${saved.school_id}) to ${saved.region}.${regionMsg}${syncMsg}`;
                setTimeout(() => this.toast = '', 6000);
            } catch (err) {
                this.addError = 'Network error while saving school. Please try again.';
            } finally {
                this.savingSchool = false;
            }
        },
        async updateSchoolField(school, payload) {
            const res = await fetch(`/api/v1/schools/${school.id}/details`, {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            if (res.ok) {
                const data = await res.json();
                if (data.school) {
                    school.delivery_status = data.school.delivery_status;
                    school.remarks = data.school.remarks || '';
                    school.authorization = data.school.authorization || '';
                    school.date_received = data.school.date_received || '';
                }
                this.toast = `Saved updates for ${school.school_name} (${school.school_id}).`;
                setTimeout(() => this.toast = '', 3500);
            }
        },
        async saveRowNotes(school) {
            await this.updateSchoolField(school, {
                remarks: school.remarks || '',
                authorization: school.authorization || ''
            });
        },
        async uploadExcel(event) {
            const file = event.target.files?.[0];
            if (!file) return;
            this.uploading = true;
            try {
                const buf = await file.arrayBuffer();
                const res = await fetch('/api/v1/excel/import', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/octet-stream' },
                    body: buf
                });
                const data = await res.json();
                if (res.ok) {
                    this.toast = `Imported ${data.schoolsUpserted.toLocaleString()} schools & ${data.regionalStatusesParsed.toLocaleString()} regional statuses!`;
                    await this.loadSchools();
                } else {
                    window.gkeNotify?.(data.error || 'Import failed', 'error', 'Import Failed');
                }
            } finally {
                this.uploading = false;
                event.target.value = '';
            }
        }
    };
}
</script>
@endsection
