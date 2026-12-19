@extends('layouts.admin')

@section('title', 'POD Photo Audit Desk')
@section('page_title', 'Proof-of-Delivery (POD) Photo Audit & Verification')

@section('content')
<div class="space-y-5" x-data="podAuditApp()" x-init="init()">

    <!-- Toast Notification -->
    <div x-show="toast" x-cloak class="p-3 bg-emerald-50 border border-emerald-300 text-emerald-900 rounded-xl text-xs font-bold flex items-center justify-between shadow-xs">
        <span x-text="toast"></span>
        <button @click="toast = ''" class="text-base leading-none">&times;</button>
    </div>

    <!-- Top Audit Stats -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Uploaded Photos</div>
            <div class="text-2xl font-black text-slate-800 mt-1" x-text="stats.total">0</div>
            <p class="text-[11px] text-slate-400 mt-0.5">Section A (4 Delivery) + Section B (2–3 IDs)</p>
        </div>
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="text-xs font-semibold text-emerald-600 uppercase tracking-wider">Approved for Clearance</div>
            <div class="text-2xl font-black text-emerald-700 mt-1" x-text="stats.approved">0</div>
            <p class="text-[11px] text-emerald-600 mt-0.5">DepEd Audit Verified</p>
        </div>
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="text-xs font-semibold text-amber-600 uppercase tracking-wider">Pending Review</div>
            <div class="text-2xl font-black text-amber-700 mt-1" x-text="stats.pending">0</div>
            <p class="text-[11px] text-amber-600 mt-0.5">Awaiting Coordinator Approval</p>
        </div>
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="text-xs font-semibold text-rose-600 uppercase tracking-wider">Rejected for Re-take</div>
            <div class="text-2xl font-black text-rose-700 mt-1" x-text="stats.rejected">0</div>
            <p class="text-[11px] text-rose-600 mt-0.5">Driver notified via live chat</p>
        </div>
    </div>

    <!-- ================================================================= -->
    <!-- VIEW 1: SCHOOL-FIRST MASTER LIST (DEFAULT)                        -->
    <!-- ================================================================= -->
    <div x-show="!selectedSchool" class="space-y-4">
        <!-- Search & Filter Toolbar -->
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80 grid grid-cols-1 md:grid-cols-12 gap-3 text-xs">
            <div class="md:col-span-4 relative">
                <i data-lucide="search" class="absolute w-4 h-4 -translate-y-1/2 left-3 top-1/2 text-slate-400"></i>
                <input type="text" x-model="searchQuery" @keydown.enter="page = 1; loadSchools()"
                       placeholder="Search 6-digit School ID (e.g. 130774), School Name, Municipality..."
                       class="w-full py-2 pl-9 pr-3 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500" />
            </div>

            <div class="md:col-span-3">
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

            <div class="md:col-span-2">
                <select x-model="selectedStatus" @change="page = 1; loadSchools()"
                        class="w-full py-2 px-2.5 bg-slate-50 border border-slate-200 rounded-lg font-semibold text-slate-700">
                    <option value="">All Schools (Photos First)</option>
                    <option value="HasPhotos">Has Uploaded POD Photos</option>
                    <option value="Done">Done / Delivered</option>
                    <option value="Pending">Pending</option>
                    <option value="Rejected">Rejected for Re-take</option>
                </select>
            </div>

            <div class="md:col-span-1">
                <button @click="page = 1; loadSchools()" class="w-full py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-lg font-bold transition">
                    Filter
                </button>
            </div>
        </div>

        <!-- Master School List Table -->
        <div class="bg-white rounded-xl shadow-xs border border-slate-200/80 overflow-hidden">
            <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between text-xs">
                <span class="font-bold text-slate-700">
                    Select a School to Inspect &amp; Audit Delivery + Signatory ID Photos
                </span>
                <span class="text-slate-500">
                    Showing <strong x-text="schools.length"></strong> of <strong x-text="total.toLocaleString()"></strong> schools
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50/70 text-slate-500 uppercase tracking-wider text-[10px] border-b border-slate-200">
                        <tr>
                            <th class="py-3 px-4">School ID &amp; Name</th>
                            <th class="py-3 px-4">Region / Division</th>
                            <th class="py-3 px-4">Delivery Status</th>
                            <th class="py-3 px-4">Delivered &amp; Physical Papers</th>
                            <th class="py-3 px-4">POD Photos Uploaded</th>
                            <th class="py-3 px-4">Remarks &amp; Authorization</th>
                            <th class="py-3 px-4 text-right">Audit Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-if="loadingList">
                            <tr><td colspan="7" class="py-10 text-center text-slate-400 font-semibold">Loading schools...</td></tr>
                        </template>
                        <template x-if="!loadingList && schools.length === 0">
                            <tr><td colspan="7" class="py-10 text-center text-slate-400 font-semibold">No schools match your filter.</td></tr>
                        </template>
                        <template x-for="s in schools" :key="s.id">
                            <tr class="hover:bg-blue-50/40 transition cursor-pointer" @click="inspectSchool(s.school_id)">
                                <td class="py-3 px-4">
                                    <span class="px-1.5 py-0.5 bg-royal-100 text-royal-800 rounded font-mono font-bold text-[10px]" x-text="s.school_id"></span>
                                    <div class="font-bold text-slate-900 mt-1" x-text="s.school_name"></div>
                                    <div class="text-[10px] text-slate-400" x-text="s.municipality + ', ' + s.division"></div>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <div class="font-bold text-slate-800" x-text="s.region"></div>
                                    <div class="text-slate-600 text-[11px]" x-text="s.division"></div>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span class="px-2.5 py-0.5 text-[11px] font-bold text-white rounded-full"
                                          :style="'background:' + statusBadgeHex(s.delivery_status)"
                                          x-text="isDone(s.delivery_status) ? 'Done' : (s.delivery_status || 'Pending')"></span>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap" @click.stop>
                                    <div class="space-y-1.5">
                                        <!-- Structured Delivered Timestamp -->
                                        <div class="text-[11px]">
                                            <span class="font-bold text-slate-400">Delivered:</span>
                                            <span class="font-semibold text-slate-800 ml-0.5"
                                                  x-text="s.delivered_at ? formatDateTimeDisplay(s.delivered_at) : (isDone(s.delivery_status) ? (s.date_received || 'Recorded') : 'Not yet')"></span>
                                        </div>
                                        <!-- Physical Papers (IAR) Turnover Status + 1-Click Coordinator Button -->
                                        <template x-if="isDone(s.delivery_status) || (s.delivery_photos_count + s.id_photos_count) > 0">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <template x-if="s.paper_turnover_status === 'Received by Coordinator'">
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-100 border border-emerald-300 text-emerald-900 text-[10px] font-black">
                                                        <span>✓</span>
                                                        <span x-text="'Papers Received: ' + formatShortDateDisplay(s.paper_turnover_date)"></span>
                                                    </span>
                                                </template>
                                                <template x-if="s.paper_turnover_status !== 'Received by Coordinator'">
                                                    <div class="flex flex-wrap items-center gap-1">
                                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-amber-100 border border-amber-300 text-amber-900 text-[10px] font-black">
                                                            Pending Hardcopy
                                                        </span>
                                                        <button type="button"
                                                                @click="markPapersReceived(s)"
                                                                :disabled="markingPaperId === s.id"
                                                                class="px-2 py-0.5 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-[10px] font-bold shadow-2xs transition disabled:opacity-50"
                                                                title="1-click: mark physical signed IAR papers received now">
                                                            <span x-text="markingPaperId === s.id ? 'Saving...' : '✓ Mark Papers Received'"></span>
                                                        </button>
                                                        <button type="button"
                                                                @click="openPaperDateModal(s)"
                                                                class="p-1 rounded-md bg-slate-100 hover:bg-slate-200 text-slate-600 transition"
                                                                title="Pick custom paper turnover date">
                                                            <i data-lucide="calendar" class="w-3 h-3"></i>
                                                        </button>
                                                    </div>
                                                </template>
                                            </div>
                                        </template>
                                    </div>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border font-bold text-[11px]"
                                         :class="(s.delivery_photos_count + s.id_photos_count) > 0
                                             ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                                             : 'bg-slate-50 border-slate-200 text-slate-500'">
                                        <span x-text="s.delivery_photos_count + '/4 Delivery'"></span>
                                        <span class="opacity-40">+</span>
                                        <span x-text="s.id_photos_count + '/3 IDs'"></span>
                                    </div>
                                    <div class="text-[10px] mt-0.5 font-semibold" x-show="(s.delivery_photos_count + s.id_photos_count) > 0">
                                        <span class="text-emerald-700" x-text="s.approved_photos_count + ' Approved'"></span>
                                        <template x-if="s.pending_photos_count > 0">
                                            <span class="text-amber-700" x-text="' • ' + s.pending_photos_count + ' Pending'"></span>
                                        </template>
                                        <template x-if="s.rejected_photos_count > 0">
                                            <span class="text-rose-700" x-text="' • ' + s.rejected_photos_count + ' Rejected'"></span>
                                        </template>
                                        <template x-if="s.has_signature">
                                            <span class="text-indigo-700"> &bull; ✓ Signed</span>
                                        </template>
                                    </div>
                                </td>
                                <td class="py-3 px-4 max-w-[220px]">
                                    <div class="font-semibold text-slate-700 truncate" x-text="s.remarks || (isDone(s.delivery_status) ? 'Delivered' : 'Not yet delivered')"></div>
                                    <div x-show="s.authorization" class="mt-1 inline-block px-1.5 py-0.5 rounded text-[10px] font-bold"
                                         :class="/need|lacking|waiting|no /i.test(s.authorization || '') ? 'bg-amber-100 text-amber-900' : 'bg-indigo-100 text-indigo-800'"
                                         x-text="s.authorization"></div>
                                </td>
                                <td class="py-3 px-4 text-right whitespace-nowrap" @click.stop>
                                    <div class="flex items-center justify-end gap-1.5">
                                        <button @click="inspectSchool(s.school_id)"
                                                class="px-3 py-1.5 bg-royal-700 hover:bg-royal-800 text-white rounded-lg font-bold text-[11px] shadow-xs transition">
                                            Inspect Photos
                                        </button>
                                        <a :href="'/reports/pdf-collage/' + encodeURIComponent(s.latest_delivery_id || s.school_id)" target="_blank"
                                           class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg font-bold text-[11px] transition">
                                            2-Pg Collage
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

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
    </div>

    <!-- ================================================================= -->
    <!-- VIEW 2: SELECTED SCHOOL PHOTO AUDIT INSPECTION DESK               -->
    <!-- ================================================================= -->
    <div x-show="selectedSchool" x-cloak class="space-y-4">
        <div class="flex items-center justify-between">
            <button @click="closeSchoolAudit()"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white hover:bg-slate-100 border border-slate-300 text-slate-800 rounded-xl text-xs font-bold shadow-xs transition">
                <span>&larr; Back to School List</span>
            </button>
            <div class="text-xs text-slate-500 font-semibold" x-show="loadingDetail">Loading photos...</div>
        </div>

        <template x-if="selectedSchool">
            <div class="bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden">
                <!-- School Delivery Header -->
                <div class="p-5 bg-slate-50 border-b border-slate-200/80 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2.5 py-0.5 text-xs font-black uppercase tracking-wider text-royal-700 bg-royal-100 rounded"
                                  x-text="'DepEd ID: ' + selectedSchool.school_id"></span>
                            <span class="px-2.5 py-0.5 text-xs font-bold text-white rounded-full"
                                  :style="'background:' + statusBadgeHex(selectedSchool.delivery_status)"
                                  x-text="'● ' + (isDone(selectedSchool.delivery_status) ? 'Done' : (selectedSchool.delivery_status || 'Pending'))"></span>
                            <span class="px-2 py-0.5 text-[11px] font-bold bg-white border border-slate-200 text-slate-700 rounded-full"
                                  x-text="selectedDeliveryPhotos.length + '/4 Delivery • ' + selectedIdPhotos.length + '/3 Signatory IDs'"></span>
                        </div>
                        <h3 class="text-lg font-black text-slate-900 mt-1.5" x-text="selectedSchool.school_name"></h3>
                        <div class="text-xs text-slate-600 font-medium mt-0.5">
                            Region: <strong class="text-slate-800" x-text="selectedSchool.region + ' (' + selectedSchool.municipality + ', ' + selectedSchool.division + ')'"></strong> &bull;
                            Contract: <strong class="text-slate-800 font-mono" x-text="selectedSchool.contract_no || '—'"></strong> &bull;
                            <strong class="text-amber-800" x-text="selectedSchool.assigned_lots_label || selectedSchool.lot_no || 'NO LOTS ASSIGNED'"></strong>
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1 flex flex-wrap gap-x-3 gap-y-1">
                            <span>Receiver: <strong class="text-slate-800" x-text="(selectedSchool.received_by || selectedSchool.contact_person || 'Pending') + ' (' + (selectedSchool.received_position || selectedSchool.contact_position || 'Custodian') + ')'"></strong></span>
                            <span>Contact: <strong class="font-mono text-slate-700" x-text="selectedSchool.received_contact || selectedSchool.contact_number || '—'"></strong></span>
                            <span>Remarks: <strong class="text-slate-700" x-text="selectedSchool.remarks || '—'"></strong></span>
                            <template x-if="selectedSchool.authorization">
                                <span class="px-1.5 py-0.5 bg-amber-100 text-amber-900 rounded font-bold" x-text="'Auth: ' + selectedSchool.authorization"></span>
                            </template>
                        </div>
                        <!-- Delivered Timestamp & Physical IAR Paper Turnover Strip -->
                        <div class="mt-2.5 flex flex-wrap items-center gap-2 text-[11px]">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-slate-700">
                                <i data-lucide="clock" class="w-3.5 h-3.5 text-royal-600"></i>
                                <span class="text-slate-400 font-bold">Delivered:</span>
                                <strong class="text-slate-900" x-text="formatDateTimeDisplay(selectedDelivery?.delivered_at || selectedSchool?.delivered_at || selectedSchool?.date_received) || 'Pending'"></strong>
                            </span>
                            <template x-if="selectedDelivery?.paper_turnover_status === 'Received by Coordinator'">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-100 border border-emerald-300 text-emerald-900 font-black">
                                    <i data-lucide="file-check-2" class="w-3.5 h-3.5 text-emerald-700"></i>
                                    <span x-text="'Papers Received: ' + formatShortDateDisplay(selectedDelivery?.paper_turnover_date)"></span>
                                </span>
                            </template>
                            <template x-if="selectedDelivery?.paper_turnover_status !== 'Received by Coordinator'">
                                <div class="inline-flex flex-wrap items-center gap-1.5">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-amber-100 border border-amber-300 text-amber-950 font-black">
                                        <i data-lucide="file-clock" class="w-3.5 h-3.5 text-amber-700"></i>
                                        <span>Physical Papers: Pending Hardcopy</span>
                                    </span>
                                    <button type="button"
                                            @click="markSelectedPapersReceived()"
                                            :disabled="markingPaperId === selectedSchool?.id"
                                            class="px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-black shadow-xs transition disabled:opacity-50">
                                        <span x-text="markingPaperId === selectedSchool?.id ? 'Saving...' : '✓ Mark Papers Received'"></span>
                                    </button>
                                    <button type="button"
                                            @click="openPaperDateModal({ id: selectedSchool.id, school_id: selectedSchool.school_id, school_name: selectedSchool.school_name, latest_delivery_id: selectedDelivery?.id, paper_turnover_date: selectedDelivery?.paper_turnover_date })"
                                            class="px-2.5 py-1 rounded-lg bg-white hover:bg-slate-100 border border-slate-300 text-slate-700 font-bold transition">
                                        Pick Date
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 flex-shrink-0">
                        <button x-show="(selectedDeliveryPhotos.length + selectedIdPhotos.length) > 0"
                                @click="approveAllSelected()"
                                class="flex items-center gap-1.5 px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-xs transition">
                            <i data-lucide="check-check" class="w-4 h-4"></i>
                            <span>Approve All Photos</span>
                        </button>
                        <a :href="'/api/v1/photo-archive/export.zip?school_id=' + encodeURIComponent(selectedSchool.school_id)"
                           class="flex items-center gap-1.5 px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 rounded-xl text-xs font-bold transition">
                            <i data-lucide="archive" class="w-4 h-4"></i>
                            <span>Export ZIP</span>
                        </a>
                        <a :href="'/reports/pdf-collage/' + encodeURIComponent(selectedDelivery?.id || selectedSchool.school_id)" target="_blank"
                           class="flex items-center gap-1.5 px-4 py-2 bg-royal-700 hover:bg-royal-800 text-white rounded-xl text-xs font-bold transition shadow-sm">
                            <i data-lucide="printer" class="w-4 h-4"></i>
                            <span>View &amp; Print 2-Page Collage</span>
                        </a>
                    </div>
                </div>

                <div class="p-6 space-y-6">
                    <!-- Empty State if Driver Has Not Uploaded Photos Yet -->
                    <template x-if="selectedDeliveryPhotos.length === 0 && selectedIdPhotos.length === 0">
                        <div class="p-8 bg-slate-50 border border-dashed border-slate-300 rounded-2xl text-center space-y-2">
                            <div class="text-sm font-black text-slate-700">No Driver POD Photos Uploaded Yet for This School</div>
                            <p class="text-xs text-slate-500 max-w-md mx-auto">
                                Once the assigned field driver captures and syncs the 4 Delivery Photos and 2–3 Signatory ID Photos via the Driver PWA (<code class="font-mono text-royal-700">/driver/pwa</code>), they will appear here for inspection &amp; approval. You can still preview the 2-Page Collage template using the button above.
                            </p>
                        </div>
                    </template>

                    <!-- SECTION A: 4 DELIVERY PHOTOS -->
                    <div x-show="selectedDeliveryPhotos.length > 0">
                        <div class="flex items-center justify-between mb-3 pb-2 border-b border-slate-100">
                            <h4 class="text-xs font-black uppercase tracking-wider text-slate-700">
                                Page 1 — Section A: Watermarked Delivery &amp; Wet-Ink Signing Photos (4 Slots)
                            </h4>
                            <span class="text-[11px] font-bold text-royal-700"
                                  x-text="selectedDeliveryPhotos.filter(p => p.audit_status === 'Approved').length + ' / ' + selectedDeliveryPhotos.length + ' Approved'"></span>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                            <template x-for="p in selectedDeliveryPhotos" :key="p.id">
                                <div class="bg-slate-50 rounded-xl border overflow-hidden flex flex-col justify-between"
                                     :class="p.audit_status === 'Rejected' ? 'border-rose-400 ring-2 ring-rose-100' : 'border-slate-200'">
                                    <div class="p-2.5 bg-white border-b border-slate-200 flex justify-between items-center text-[11px]">
                                        <span class="font-bold text-slate-800 truncate" x-text="p.slot_code"></span>
                                        <span class="px-1.5 py-0.5 text-[9px] font-bold rounded"
                                              :class="{
                                                  'bg-emerald-100 text-emerald-800': p.audit_status === 'Approved',
                                                  'bg-rose-100 text-rose-800': p.audit_status === 'Rejected',
                                                  'bg-amber-100 text-amber-800': p.audit_status !== 'Approved' && p.audit_status !== 'Rejected'
                                              }"
                                              x-text="p.audit_status || 'Pending'"></span>
                                    </div>

                                    <div @click="if (!p.is_missing && p.watermarked_path) openLightbox(p)"
                                         class="aspect-[4/3] overflow-hidden relative group"
                                         :class="p.is_missing || !p.watermarked_path ? 'bg-rose-50 flex items-center justify-center p-3 text-center' : 'bg-slate-900 cursor-zoom-in'">
                                        <template x-if="!p.is_missing && p.watermarked_path">
                                            <img :src="p.watermarked_path" :alt="p.slot_label" loading="lazy"
                                                 @error="p.is_missing = true; p.missing_reason = 'Photo could not be loaded — driver re-capture required.'"
                                                 class="w-full h-full object-cover group-hover:scale-105 transition duration-300" />
                                        </template>
                                        <template x-if="p.is_missing || !p.watermarked_path">
                                            <div class="space-y-1">
                                                <div class="text-[11px] font-black uppercase text-rose-700">Missing Upload</div>
                                                <p class="text-[10px] font-semibold text-rose-600 leading-tight"
                                                   x-text="p.missing_reason || 'Photo file missing — driver re-capture required.'"></p>
                                            </div>
                                        </template>
                                        <span x-show="!p.is_missing && p.watermarked_path"
                                              class="absolute bottom-1.5 right-1.5 px-1.5 py-0.5 bg-black/70 text-white text-[9px] rounded opacity-0 group-hover:opacity-100 transition">Click to zoom</span>
                                    </div>

                                    <div class="p-2.5 bg-white border-t border-slate-200 space-y-2">
                                        <p class="text-[10px] font-semibold text-slate-700 line-clamp-2" x-text="p.slot_label"></p>
                                        <div class="flex flex-wrap items-center gap-1">
                                            <span x-show="p.watermarked_sha256"
                                                  :title="'SHA-256: ' + (p.watermarked_sha256 || '') + (p.original_sha256 ? ' | Orig: ' + p.original_sha256 : '')"
                                                  class="px-1.5 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-800 text-[9px] font-mono font-bold">
                                                ✓ SHA-256
                                            </span>
                                            <span x-show="Number(p.geofence_flagged) === 1"
                                                  class="px-1.5 py-0.5 rounded bg-rose-100 border border-rose-300 text-rose-800 text-[9px] font-bold"
                                                  x-text="'⚠ Geofence ' + Math.round(p.geofence_distance_m || 0) + 'm'"></span>
                                            <span x-show="Number(p.time_drift_flagged) === 1"
                                                  class="px-1.5 py-0.5 rounded bg-amber-100 border border-amber-300 text-amber-900 text-[9px] font-bold"
                                                  x-text="'⚠ Time Drift ' + Math.round((p.time_drift_seconds || 0) / 60) + 'm'"></span>
                                        </div>
                                        <div x-show="p.rejection_reason" x-cloak class="p-1.5 bg-rose-50 border border-rose-200 rounded text-[10px] text-rose-800 font-semibold">
                                            Remark: <span x-text="p.rejection_reason"></span>
                                        </div>
                                        <div class="flex items-center gap-1.5">
                                            <button @click="approvePhoto(p)"
                                                    class="flex-1 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-[10px] font-bold transition">
                                                ✓ Approve
                                            </button>
                                            <button @click="openRejectModal(p)"
                                                    class="flex-1 py-1 bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 rounded text-[10px] font-bold transition">
                                                ✕ Reject
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- SECTION B: 2-3 PHYSICAL SIGNATORY ID PHOTOS -->
                    <div x-show="selectedIdPhotos.length > 0">
                        <div class="flex items-center justify-between mb-3 pb-2 border-b border-slate-100">
                            <h4 class="text-xs font-black uppercase tracking-wider text-slate-700">
                                Page 2 — Section B: Uploaded Signatory / Inspector Physical IDs (PRC, UMID, DepEd ID)
                            </h4>
                            <span class="text-[11px] font-bold text-royal-700"
                                  x-text="selectedIdPhotos.filter(p => p.audit_status === 'Approved').length + ' / ' + selectedIdPhotos.length + ' Approved'"></span>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <template x-for="p in selectedIdPhotos" :key="p.id">
                                <div class="bg-slate-50 rounded-xl border overflow-hidden flex flex-col justify-between"
                                     :class="p.audit_status === 'Rejected' ? 'border-rose-400 ring-2 ring-rose-100' : 'border-slate-200'">
                                    <div class="p-2.5 bg-white border-b border-slate-200 flex justify-between items-center text-[11px]">
                                        <span class="font-bold text-slate-800 truncate" x-text="p.slot_code + ' • ' + p.slot_label"></span>
                                        <span class="px-1.5 py-0.5 text-[9px] font-bold rounded flex-shrink-0"
                                              :class="{
                                                  'bg-emerald-100 text-emerald-800': p.audit_status === 'Approved',
                                                  'bg-rose-100 text-rose-800': p.audit_status === 'Rejected',
                                                  'bg-amber-100 text-amber-800': p.audit_status !== 'Approved' && p.audit_status !== 'Rejected'
                                              }"
                                              x-text="p.audit_status || 'Pending'"></span>
                                    </div>

                                    <div @click="if (!p.is_missing && p.watermarked_path) openLightbox(p)"
                                         class="aspect-[3/2] overflow-hidden relative group"
                                         :class="p.is_missing || !p.watermarked_path ? 'bg-rose-50 flex items-center justify-center p-3 text-center' : 'bg-slate-100 cursor-zoom-in'">
                                        <template x-if="!p.is_missing && p.watermarked_path">
                                            <img :src="p.watermarked_path" :alt="p.slot_label" loading="lazy"
                                                 @error="p.is_missing = true; p.missing_reason = 'Signatory ID photo could not be loaded — driver re-capture required.'"
                                                 class="w-full h-full object-contain group-hover:scale-105 transition duration-300" />
                                        </template>
                                        <template x-if="p.is_missing || !p.watermarked_path">
                                            <div class="space-y-1">
                                                <div class="text-[11px] font-black uppercase text-rose-700">Missing ID Upload</div>
                                                <p class="text-[10px] font-semibold text-rose-600 leading-tight"
                                                   x-text="p.missing_reason || 'ID photo file missing — driver re-capture required.'"></p>
                                            </div>
                                        </template>
                                    </div>

                                    <div class="p-2.5 bg-white border-t border-slate-200 space-y-2">
                                        <div class="flex flex-wrap items-center gap-1">
                                            <span x-show="p.watermarked_sha256"
                                                  :title="'SHA-256: ' + (p.watermarked_sha256 || '') + (p.original_sha256 ? ' | Orig: ' + p.original_sha256 : '')"
                                                  class="px-1.5 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-800 text-[9px] font-mono font-bold">
                                                ✓ SHA-256
                                            </span>
                                            <span x-show="Number(p.geofence_flagged) === 1"
                                                  class="px-1.5 py-0.5 rounded bg-rose-100 border border-rose-300 text-rose-800 text-[9px] font-bold"
                                                  x-text="'⚠ Geofence ' + Math.round(p.geofence_distance_m || 0) + 'm'"></span>
                                            <span x-show="Number(p.time_drift_flagged) === 1"
                                                  class="px-1.5 py-0.5 rounded bg-amber-100 border border-amber-300 text-amber-900 text-[9px] font-bold"
                                                  x-text="'⚠ Time Drift ' + Math.round((p.time_drift_seconds || 0) / 60) + 'm'"></span>
                                        </div>
                                        <div x-show="p.rejection_reason" x-cloak class="p-1.5 bg-rose-50 border border-rose-200 rounded text-[10px] text-rose-800 font-semibold">
                                            Remark: <span x-text="p.rejection_reason"></span>
                                        </div>
                                        <div class="flex items-center gap-1.5">
                                            <button @click="approvePhoto(p)"
                                                    class="flex-1 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-[10px] font-bold transition">
                                                ✓ Approve ID
                                            </button>
                                            <button @click="openRejectModal(p)"
                                                    class="flex-1 py-1 bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 rounded text-[10px] font-bold transition">
                                                ✕ Reject for Re-take
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                    <!-- HQ AUDIT ONLY: RECEIVER SIGN-OFF & DIGITAL SIGNATURE (Excluded from 2-Page DepEd PDF Collage) -->
                    <div class="rounded-2xl border border-indigo-200 bg-gradient-to-br from-indigo-50/60 via-white to-slate-50 p-5 space-y-4">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-indigo-100">
                            <div>
                                <div class="flex items-center gap-2">
                                    <i data-lucide="pen-tool" class="w-4 h-4 text-indigo-700"></i>
                                    <h4 class="text-xs font-black uppercase tracking-wider text-indigo-950">
                                        Receiver Sign-Off &amp; Digital Handover Receipt
                                    </h4>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase"
                                          :class="(selectedDelivery?.receiver_signature || selectedDelivery?.signature_data) ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600'"
                                          x-text="(selectedDelivery?.receiver_signature || selectedDelivery?.signature_data) ? '✓ Digital Signature On File' : 'No Signature Captured'"></span>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-0.5">
                                    Digital handover receipt for HQ audit &amp; billing verification &mdash; kept in Admin POD Audit only (excluded from printed 2-Page DepEd PDF Collage).
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-stretch">
                            <!-- Receiver Metadata -->
                            <div class="lg:col-span-7 grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                                <div class="p-3 bg-white rounded-xl border border-slate-200/80">
                                    <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Received By (Name)</span>
                                    <span class="block mt-1 font-bold text-slate-900"
                                          x-text="selectedDelivery?.receiver_name || selectedDelivery?.recipient_name || selectedSchool.received_by || selectedSchool.contact_person || 'Not recorded'"></span>
                                </div>
                                <div class="p-3 bg-white rounded-xl border border-slate-200/80">
                                    <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Position / Designation</span>
                                    <span class="block mt-1 font-bold text-slate-900"
                                          x-text="selectedDelivery?.receiver_designation || selectedDelivery?.recipient_designation || selectedSchool.received_position || selectedSchool.contact_position || 'Not recorded'"></span>
                                </div>
                                <div class="p-3 bg-white rounded-xl border border-slate-200/80">
                                    <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Receiver Mobile Number</span>
                                    <template x-if="selectedDelivery?.receiver_mobile || selectedDelivery?.recipient_contact || selectedSchool.received_contact || selectedSchool.contact_number">
                                        <a :href="'tel:' + (selectedDelivery?.receiver_mobile || selectedDelivery?.recipient_contact || selectedSchool.received_contact || selectedSchool.contact_number)"
                                           class="inline-flex items-center gap-1.5 mt-1 font-mono font-bold text-royal-700 hover:underline">
                                            <span x-text="selectedDelivery?.receiver_mobile || selectedDelivery?.recipient_contact || selectedSchool.received_contact || selectedSchool.contact_number"></span>
                                        </a>
                                    </template>
                                    <template x-if="!(selectedDelivery?.receiver_mobile || selectedDelivery?.recipient_contact || selectedSchool.received_contact || selectedSchool.contact_number)">
                                        <span class="block mt-1 font-semibold text-slate-400">Not recorded</span>
                                    </template>
                                </div>
                                <div class="p-3 bg-white rounded-xl border border-slate-200/80">
                                    <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Delivered / Signed Timestamp</span>
                                    <span class="block mt-1 font-bold text-slate-800"
                                          x-text="formatDateTimeDisplay(selectedDelivery?.delivered_at || selectedDelivery?.date_received || selectedSchool.date_received) || 'Pending'"></span>
                                </div>
                            </div>

                            <!-- Digital Signature Pad Preview -->
                            <div class="lg:col-span-5 flex flex-col justify-between p-3 bg-white rounded-xl border border-slate-200/80">
                                <div class="flex items-center justify-between text-[10px] mb-2">
                                    <span class="font-bold uppercase tracking-wider text-slate-400">Receiver Digital Signature</span>
                                    <span x-show="selectedDelivery?.receiver_signature || selectedDelivery?.signature_data"
                                          class="text-indigo-700 font-bold">HQ Audit Copy</span>
                                </div>
                                <template x-if="selectedDelivery?.receiver_signature || selectedDelivery?.signature_data">
                                    <div @click="openLightbox({ slot_code: 'SIGNATURE', slot_label: 'Receiver Digital Signature — ' + (selectedDelivery?.receiver_name || selectedDelivery?.recipient_name || selectedSchool.school_name), watermarked_path: selectedDelivery?.receiver_signature || selectedDelivery?.signature_data })"
                                         class="h-28 rounded-lg border border-slate-200 bg-white flex items-center justify-center p-2 cursor-zoom-in hover:border-indigo-400 transition">
                                        <img :src="selectedDelivery?.receiver_signature || selectedDelivery?.signature_data"
                                             alt="Receiver Digital Signature"
                                             class="max-h-full max-w-full object-contain" />
                                    </div>
                                </template>
                                <template x-if="!(selectedDelivery?.receiver_signature || selectedDelivery?.signature_data)">
                                    <div class="h-28 rounded-lg border border-dashed border-slate-200 bg-slate-50 flex flex-col items-center justify-center text-center px-3 text-[11px] text-slate-400">
                                        <span class="font-semibold text-slate-500">No e-signature captured yet</span>
                                        <span class="text-[10px] mt-0.5">Captured in Driver Portal Section B during handover</span>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>

    <!-- MODAL: PICK PHYSICAL PAPER (IAR) TURNOVER DATE -->
    <div x-show="paperDateModalOpen" x-cloak @keydown.escape.window="if (paperDateModalOpen) paperDateModalOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/55 backdrop-blur-xs">
        <div @click.away="paperDateModalOpen = false"
             class="w-full max-w-sm bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-5 py-3.5 bg-emerald-700 text-white flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i data-lucide="file-check-2" class="w-4 h-4"></i>
                    <h3 class="text-sm font-black">Physical IAR Paper Turnover Date</h3>
                </div>
                <button type="button" @click="paperDateModalOpen = false" class="text-emerald-100 hover:text-white text-lg leading-none">&times;</button>
            </div>
            <form @submit.prevent="confirmCustomPaperDate()" class="p-5 space-y-4 text-xs">
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="font-bold text-slate-900" x-text="paperDateTarget?.school_name || 'School Delivery'"></div>
                    <div class="text-[10px] font-mono text-slate-500 mt-0.5" x-text="paperDateTarget?.school_id ? ('DepEd ID: ' + paperDateTarget.school_id) : ''"></div>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Date Physical Signed IAR Papers Received *</label>
                    <input type="date" x-model="customPaperDate" required
                           class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="paperDateModalOpen = false" class="px-3.5 py-2 bg-slate-100 rounded-lg font-bold text-slate-700">Cancel</button>
                    <button type="submit" :disabled="savingPaperDate" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-black disabled:opacity-50">
                        <span x-text="savingPaperDate ? 'Saving...' : '✓ Confirm Papers Received'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: REJECT FOR RE-TAKE WITH REMARKS -->
    <div x-show="rejectModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/55 backdrop-blur-xs">
        <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-5 py-4 bg-rose-700 text-white flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i data-lucide="alert-triangle" class="w-5 h-5"></i>
                    <h3 class="text-sm font-bold">Reject Photo for Re-take</h3>
                </div>
                <button @click="rejectModalOpen = false" class="text-rose-200 hover:text-white text-lg">&times;</button>
            </div>
            <form @submit.prevent="confirmReject()" class="p-5 space-y-4 text-xs">
                <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl">
                    <div class="font-bold text-slate-900" x-text="selectedSchool?.school_name"></div>
                    <div class="text-slate-500 mt-0.5" x-text="(rejectTargetPhoto?.slot_code || '') + ' — ' + (rejectTargetPhoto?.slot_label || '')"></div>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Rejection Remarks (Sent to Field Driver) *</label>
                    <textarea x-model="rejectRemarks" required rows="3"
                              placeholder="e.g. School ID whiteboard is blurry / ID corner cropped — please re-capture clearly."
                              class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-rose-500"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t">
                    <button type="button" @click="rejectModalOpen = false" class="px-4 py-2 bg-slate-100 rounded-lg font-bold text-slate-700">Cancel</button>
                    <button type="submit" :disabled="submittingReject" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-lg font-bold">
                        <span x-text="submittingReject ? 'Saving...' : 'Confirm Reject & Notify Driver'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- LIGHTBOX MODAL FOR FULL-SIZE PHOTO INSPECTION -->
    <div x-show="lightboxPhoto" x-cloak @click="lightboxPhoto = null"
         class="fixed inset-0 z-50 flex items-center justify-center p-6 bg-slate-950/85 backdrop-blur-xs cursor-zoom-out">
        <div class="max-w-4xl w-full bg-white rounded-2xl overflow-hidden shadow-2xl" @click.stop>
            <div class="px-4 py-3 bg-royal-sidebar text-white flex items-center justify-between text-xs">
                <span class="font-bold" x-text="(lightboxPhoto?.slot_code || '') + ' — ' + (lightboxPhoto?.slot_label || '')"></span>
                <button @click="lightboxPhoto = null" class="text-blue-200 hover:text-white font-black text-base">&times;</button>
            </div>
            <div class="bg-slate-900 flex items-center justify-center max-h-[75vh] overflow-hidden">
                <img :src="lightboxPhoto?.watermarked_path" class="max-h-[75vh] w-auto object-contain" />
            </div>
        </div>
    </div>

</div>

<script>
function podAuditApp() {
    return {
        authUser: window.__GKE_USER__ || null,
        stats: { total: 0, approved: 0, pending: 0, rejected: 0 },

        // School-First Master List State
        schools: [],
        regions: [],
        divisions: [],
        total: 0,
        page: 1,
        limit: 30,
        searchQuery: '',
        selectedRegion: 'All Regions',
        selectedDivision: '',
        selectedStatus: '',
        isRegionLocked: false,
        loadingList: false,

        // Selected School Detail State
        selectedSchool: null,
        selectedDelivery: null,
        selectedDeliveryPhotos: [],
        selectedIdPhotos: [],
        loadingDetail: false,

        toast: '',
        lightboxPhoto: null,
        rejectModalOpen: false,
        rejectTargetPhoto: null,
        rejectRemarks: '',
        submittingReject: false,
        markingPaperId: null,
        paperDateModalOpen: false,
        paperDateTarget: null,
        customPaperDate: new Date().toISOString().slice(0, 10),
        savingPaperDate: false,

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
            if (!val) return 'Today';
            const d = new Date(String(val).trim());
            if (Number.isNaN(d.getTime())) return String(val).slice(0, 10);
            return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
        },
        openPaperDateModal(schoolObj) {
            this.paperDateTarget = schoolObj;
            this.customPaperDate = schoolObj?.paper_turnover_date
                ? String(schoolObj.paper_turnover_date).slice(0, 10)
                : new Date().toISOString().slice(0, 10);
            this.paperDateModalOpen = true;
            this.$nextTick(() => lucide.createIcons());
        },
        async markPapersReceived(schoolObj, customDate = null) {
            if (!schoolObj) return;
            this.markingPaperId = schoolObj.id;
            try {
                const endpoint = schoolObj.latest_delivery_id
                    ? `/api/v1/deliveries/${encodeURIComponent(schoolObj.latest_delivery_id)}/paper-turnover`
                    : `/api/v1/schools/${encodeURIComponent(schoolObj.id)}/paper-turnover`;
                const body = { paper_turnover_status: 'Received by Coordinator' };
                if (customDate) body.paper_turnover_date = customDate;
                const res = await fetch(endpoint, {
                    method: 'PATCH',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(body)
                });
                const data = await res.json();
                if (!res.ok) {
                    window.gkeNotify?.(data.error || 'Failed to mark papers received.', 'error');
                    return;
                }
                schoolObj.paper_turnover_status = data.paper_turnover_status;
                schoolObj.paper_turnover_date = data.paper_turnover_date;
                if (data.delivery_id && !schoolObj.latest_delivery_id) schoolObj.latest_delivery_id = data.delivery_id;
                if (this.selectedSchool && Number(this.selectedSchool.id) === Number(schoolObj.id) && this.selectedDelivery) {
                    this.selectedDelivery.paper_turnover_status = data.paper_turnover_status;
                    this.selectedDelivery.paper_turnover_date = data.paper_turnover_date;
                }
                this.toast = `Physical IAR papers marked Received for ${schoolObj.school_name || schoolObj.school_id} (${this.formatShortDateDisplay(data.paper_turnover_date)}).`;
                setTimeout(() => this.toast = '', 4000);
            } finally {
                this.markingPaperId = null;
            }
        },
        async markSelectedPapersReceived() {
            if (!this.selectedSchool) return;
            await this.markPapersReceived({
                id: this.selectedSchool.id,
                school_id: this.selectedSchool.school_id,
                school_name: this.selectedSchool.school_name,
                latest_delivery_id: this.selectedDelivery?.id || null
            });
            await this.inspectSchool(this.selectedSchool.school_id);
        },
        async confirmCustomPaperDate() {
            if (!this.paperDateTarget || !this.customPaperDate) return;
            this.savingPaperDate = true;
            try {
                await this.markPapersReceived(this.paperDateTarget, this.customPaperDate);
                this.paperDateModalOpen = false;
                if (this.selectedSchool && Number(this.selectedSchool.id) === Number(this.paperDateTarget.id)) {
                    await this.inspectSchool(this.selectedSchool.school_id);
                } else {
                    await this.loadSchools();
                }
            } finally {
                this.savingPaperDate = false;
            }
        },

        isDone(st) {
            return ['done', 'delivered', 'completed'].includes(String(st || '').toLowerCase());
        },
        statusBadgeHex(st) {
            const s = String(st || '').toLowerCase();
            if (s === 'rejected' || s === 'delayed') return '#dc2626';
            if (s === 'done' || s === 'delivered' || s === 'completed') return '#16a34a';
            if (s === 'in-transit') return '#2563eb';
            return '#d97706';
        },

        async init() {
            if (this.authUser && this.authUser.role === 'Region Coordinator' && this.authUser.assigned_region && this.authUser.assigned_region !== 'All Regions') {
                this.isRegionLocked = true;
                this.selectedRegion = this.authUser.assigned_region;
            }
            await Promise.all([this.loadStats(), this.loadSchools()]);

            const urlP = new URLSearchParams(window.location.search);
            const preselect = urlP.get('school');
            if (preselect) {
                await this.inspectSchool(preselect);
            }
            this.$nextTick(() => lucide.createIcons());
        },

        async loadStats() {
            const res = await fetch('/api/v1/pod-audit', { cache: 'no-store' });
            if (res.ok) {
                const data = await res.json();
                this.stats = data.stats || this.stats;
            }
        },

        async loadSchools() {
            this.loadingList = true;
            try {
                const p = new URLSearchParams({
                    page: this.page,
                    limit: this.limit,
                    q: this.searchQuery,
                    region: this.selectedRegion,
                    division: this.selectedDivision,
                    status: this.selectedStatus,
                    sort: 'photos_first'
                });
                const res = await fetch('/api/v1/schools?' + p.toString(), { cache: 'no-store' });
                if (res.ok) {
                    const data = await res.json();
                    this.schools = data.schools || [];
                    this.total = data.total || 0;
                    this.regions = data.regions || [];
                    this.divisions = data.divisions || [];
                    this.$nextTick(() => lucide.createIcons());
                }
            } finally {
                this.loadingList = false;
            }
        },

        async inspectSchool(schoolCode) {
            this.loadingDetail = true;
            try {
                const res = await fetch('/api/v1/pod-audit/school/' + encodeURIComponent(schoolCode), { cache: 'no-store' });
                if (res.ok) {
                    const data = await res.json();
                    this.selectedSchool = data.school;
                    this.selectedDelivery = data.delivery;
                    this.selectedDeliveryPhotos = data.delivery_photos || [];
                    this.selectedIdPhotos = data.id_photos || [];
                    this.$nextTick(() => lucide.createIcons());
                }
            } finally {
                this.loadingDetail = false;
            }
        },

        closeSchoolAudit() {
            this.selectedSchool = null;
            this.selectedDelivery = null;
            this.selectedDeliveryPhotos = [];
            this.selectedIdPhotos = [];
            this.loadStats();
            this.loadSchools();
        },

        openLightbox(photo) {
            this.lightboxPhoto = photo;
        },

        async approvePhoto(photo) {
            const res = await fetch(`/api/v1/pod-photos/${photo.id}/audit`, {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ audit_status: 'Approved', rejection_reason: '' })
            });
            if (res.ok) {
                await Promise.all([this.loadStats(), this.inspectSchool(this.selectedSchool.school_id)]);
                this.toast = `Approved ${photo.slot_code} for ${this.selectedSchool.school_name}!`;
                setTimeout(() => this.toast = '', 3500);
            }
        },

        async approveAllSelected() {
            const photos = [...this.selectedDeliveryPhotos, ...this.selectedIdPhotos];
            for (const p of photos) {
                await fetch(`/api/v1/pod-photos/${p.id}/audit`, {
                    method: 'PATCH',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ audit_status: 'Approved', rejection_reason: '' })
                });
            }
            await Promise.all([this.loadStats(), this.inspectSchool(this.selectedSchool.school_id)]);
            this.toast = `All ${photos.length} POD & Signatory ID photos approved for ${this.selectedSchool.school_name}! Ready to print 2-Page Collage.`;
            setTimeout(() => this.toast = '', 4500);
        },

        openRejectModal(photo) {
            this.rejectTargetPhoto = photo;
            this.rejectRemarks = photo.rejection_reason || '';
            this.rejectModalOpen = true;
            this.$nextTick(() => lucide.createIcons());
        },

        async confirmReject() {
            if (!this.rejectTargetPhoto || !this.rejectRemarks.trim()) return;
            this.submittingReject = true;
            try {
                const res = await fetch(`/api/v1/pod-photos/${this.rejectTargetPhoto.id}/audit`, {
                    method: 'PATCH',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        audit_status: 'Rejected',
                        rejection_reason: this.rejectRemarks.trim()
                    })
                });
                if (res.ok) {
                    this.rejectModalOpen = false;
                    await Promise.all([this.loadStats(), this.inspectSchool(this.selectedSchool.school_id)]);
                    this.toast = `Rejected ${this.rejectTargetPhoto.slot_code} for re-take. Driver notified in live chat & map pin flagged Red.`;
                    setTimeout(() => this.toast = '', 5000);
                }
            } finally {
                this.submittingReject = false;
            }
        }
    };
}
</script>
@endsection
