@extends('layouts.admin')

@section('title', 'IAR Chain-of-Custody')
@section('page_title', 'Physical Inspection & Acceptance Report (IAR) Chain-of-Custody Tracker')

@section('content')
<div class="space-y-6" x-data="iarCustodyApp()" x-init="init()">

    <!-- Feedback Toast -->
    <div x-show="toast" x-cloak x-transition
         class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-300 text-emerald-900 text-xs font-bold flex items-center justify-between shadow-sm">
        <div class="flex items-center gap-2">
            <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-600"></i>
            <span x-text="toast"></span>
        </div>
        <button type="button" @click="toast = ''" class="text-emerald-700 hover:text-emerald-950 font-black">&times;</button>
    </div>

    <div x-show="errorMsg" x-cloak x-transition
         class="p-3.5 rounded-xl bg-rose-50 border border-rose-300 text-rose-900 text-xs font-bold flex items-center justify-between shadow-sm">
        <div class="flex items-center gap-2">
            <i data-lucide="alert-circle" class="w-4 h-4 text-rose-600"></i>
            <span x-text="errorMsg"></span>
        </div>
        <button type="button" @click="errorMsg = ''" class="text-rose-700 hover:text-rose-950 font-black">&times;</button>
    </div>

    <!-- Stage Progress Overview Cards (Clickable Stage Filters) -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <!-- Stage 1 -->
        <button type="button" @click="toggleStageFilter('Signed at School')"
                class="text-left p-4 bg-white rounded-xl shadow-xs border transition"
                :class="statusFilter === 'Signed at School' ? 'border-blue-500 ring-2 ring-blue-100' : 'border-slate-200/80 hover:border-blue-300'">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <span class="text-[10px] font-black uppercase tracking-wider text-blue-600 bg-blue-50 px-2 py-0.5 rounded">Stage 1</span>
                <i data-lucide="pen-tool" class="w-4 h-4 text-blue-600"></i>
            </div>
            <div class="text-2xl font-black text-slate-800 mt-2" x-text="counts.signed">0</div>
            <p class="text-xs font-bold text-slate-700">Signed at School</p>
            <p class="text-[11px] text-slate-400">Wet-ink by School Signatories</p>
        </button>

        <!-- Stage 2 -->
        <button type="button" @click="toggleStageFilter('In-Transit')"
                class="text-left p-4 bg-white rounded-xl shadow-xs border transition"
                :class="statusFilter === 'In-Transit' ? 'border-amber-500 ring-2 ring-amber-100' : 'border-slate-200/80 hover:border-amber-300'">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <span class="text-[10px] font-black uppercase tracking-wider text-amber-600 bg-amber-50 px-2 py-0.5 rounded">Stage 2</span>
                <i data-lucide="truck" class="w-4 h-4 text-amber-600"></i>
            </div>
            <div class="text-2xl font-black text-slate-800 mt-2" x-text="counts.in_transit">0</div>
            <p class="text-xs font-bold text-slate-700">In-Transit Custody</p>
            <p class="text-[11px] text-slate-400">Driver Document Pouch</p>
        </button>

        <!-- Stage 3 -->
        <button type="button" @click="toggleStageFilter('Received at Warehouse')"
                class="text-left p-4 bg-white rounded-xl shadow-xs border transition"
                :class="statusFilter === 'Received at Warehouse' ? 'border-purple-500 ring-2 ring-purple-100' : 'border-slate-200/80 hover:border-purple-300'">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <span class="text-[10px] font-black uppercase tracking-wider text-purple-600 bg-purple-50 px-2 py-0.5 rounded">Stage 3</span>
                <i data-lucide="archive" class="w-4 h-4 text-purple-600"></i>
            </div>
            <div class="text-2xl font-black text-slate-800 mt-2" x-text="counts.warehouse">0</div>
            <p class="text-xs font-bold text-slate-700">Received at Warehouse</p>
            <p class="text-[11px] text-slate-400">Tiguman / Cebu Vault Verified</p>
        </button>

        <!-- Stage 4 -->
        <button type="button" @click="toggleStageFilter('Submitted to DepEd')"
                class="text-left p-4 bg-white rounded-xl shadow-xs border transition"
                :class="statusFilter === 'Submitted to DepEd' ? 'border-emerald-500 ring-2 ring-emerald-100' : 'border-slate-200/80 hover:border-emerald-300'">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <span class="text-[10px] font-black uppercase tracking-wider text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded">Stage 4</span>
                <i data-lucide="check-check" class="w-4 h-4 text-emerald-600"></i>
            </div>
            <div class="text-2xl font-black text-emerald-700 mt-2" x-text="counts.submitted">0</div>
            <p class="text-xs font-bold text-emerald-800">Submitted to DepEd</p>
            <p class="text-[11px] text-emerald-600">Cleared for Billing</p>
        </button>
    </div>

    <!-- Active Documents Custody List -->
    <div class="bg-white rounded-xl shadow-xs border border-slate-200/80 p-5">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-4 mb-4 border-b border-slate-100">
            <div>
                <div class="flex items-center gap-2">
                    <h3 class="text-sm font-bold text-slate-800">Physical IAR / PTR / DR Custody Manifest</h3>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-indigo-50 text-indigo-800 border border-indigo-200"
                          x-text="(project?.code || 'ACTIVE') + ' • ' + counts.total + ' Docs'"></span>
                    <button x-show="statusFilter !== 'all'" x-cloak type="button" @click="statusFilter = 'all'; loadDocuments()"
                            class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 hover:bg-slate-200 text-slate-700">
                        Clear Stage Filter &times;
                    </button>
                </div>
                <p class="text-xs text-slate-500 mt-0.5">Every physical wet-ink IAR, PTR, and Delivery Receipt packet is logged at each handoff to prevent loss and billing holdups.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div class="relative w-64">
                    <i data-lucide="barcode" class="absolute w-4 h-4 -translate-y-1/2 left-3 top-1/2 text-slate-400"></i>
                    <input type="text" x-model="searchQuery" @input.debounce.250ms="loadDocuments()"
                           placeholder="Search Barcode / IAR # / School..."
                           class="w-full py-1.5 pl-9 pr-3 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500" />
                </div>
                <button type="button" @click="openNewModal()"
                        class="px-3 py-1.5 bg-royal-600 hover:bg-royal-700 text-white rounded-lg text-xs font-bold transition shadow-xs flex items-center gap-1.5">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                    <span>Log IAR / Handoff</span>
                </button>
            </div>
        </div>

        <!-- Table of IAR Documents -->
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="text-slate-400 uppercase tracking-wider bg-slate-50 border-y border-slate-100">
                    <tr>
                        <th class="py-3 px-3">IAR Number</th>
                        <th class="py-3 px-3">DepEd School</th>
                        <th class="py-3 px-3">Physical Barcode</th>
                        <th class="py-3 px-3">Current Holder</th>
                        <th class="py-3 px-3">Current Location</th>
                        <th class="py-3 px-3">Status Stage</th>
                        <th class="py-3 px-3">Signed / Condition</th>
                        <th class="py-3 px-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-if="loading">
                        <tr>
                            <td colspan="8" class="py-8 text-center text-slate-400 font-semibold">Loading physical IAR custody records...</td>
                        </tr>
                    </template>
                    <template x-if="!loading && documents.length === 0">
                        <tr>
                            <td colspan="8" class="py-10 text-center text-slate-500">
                                <div class="font-bold text-slate-700">No physical IAR documents logged for this filter yet.</div>
                                <p class="text-[11px] text-slate-400 mt-1">Completed driver POD syncs automatically register Stage 1 IAR records here, or click <strong>Log IAR / Handoff</strong> above.</p>
                            </td>
                        </tr>
                    </template>
                    <template x-for="doc in documents" :key="doc.id">
                        <tr class="hover:bg-slate-50/80 transition align-top">
                            <td class="py-3.5 px-3">
                                <div class="font-mono font-bold text-royal-700" x-text="doc.iar_number"></div>
                                <div x-show="doc.custodian_name" class="text-[10px] text-slate-500 mt-0.5 truncate max-w-[180px]" :title="doc.custodian_name" x-text="'Custodian: ' + doc.custodian_name"></div>
                            </td>
                            <td class="py-3.5 px-3">
                                <span class="font-bold text-slate-800" x-text="doc.school_name || 'Unlinked School'"></span>
                                <span class="block text-[11px] text-slate-500" x-text="(doc.school_code ? 'ID: ' + doc.school_code : 'Delivery #' + doc.delivery_id) + (doc.region ? ' • ' + doc.region : '')"></span>
                            </td>
                            <td class="py-3.5 px-3 font-mono text-slate-600" x-text="doc.physical_barcode"></td>
                            <td class="py-3.5 px-3 font-semibold text-slate-800" x-text="doc.current_holder_name"></td>
                            <td class="py-3.5 px-3 text-slate-600">
                                <div x-text="doc.current_location"></div>
                                <div x-show="doc.remarks" class="text-[10px] text-slate-400 mt-1 whitespace-pre-line max-w-[230px]" x-text="latestRemarkLine(doc.remarks)"></div>
                            </td>
                            <td class="py-3.5 px-3">
                                <span class="px-2 py-0.5 text-[10px] font-bold rounded-full whitespace-nowrap"
                                      :class="stageBadgeClass(doc.status)"
                                      x-text="'● ' + doc.status"></span>
                            </td>
                            <td class="py-3.5 px-3 text-slate-500">
                                <div class="font-medium" x-text="doc.school_signed_date || '—'"></div>
                                <div class="text-[10px] text-slate-400" x-text="doc.inspection_status || 'Complete Wet-Ink'"></div>
                            </td>
                            <td class="py-3.5 px-3 text-right whitespace-nowrap">
                                <button type="button" @click="openHandoff(doc)"
                                        class="px-2.5 py-1 rounded font-bold transition shadow-xs"
                                        :class="doc.status === 'Submitted to DepEd'
                                            ? 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200'
                                            : 'bg-royal-600 hover:bg-royal-700 text-white'">
                                    <span x-text="doc.status === 'Submitted to DepEd' ? 'Cleared (Edit)' : 'Transfer Custody'"></span>
                                </button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    <!-- MODAL 1: Transfer Physical IAR Custody -->
    <div x-show="handoffModal" x-cloak class="relative z-50">
        <div x-show="handoffModal" x-transition.opacity class="fixed inset-0 bg-slate-900/40" @click="handoffModal = false"></div>
        <div class="fixed inset-0 flex items-center justify-center p-4">
            <div x-show="handoffModal" x-transition class="w-full max-w-md bg-white rounded-xl shadow-2xl p-6 border border-slate-200">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <div class="flex items-center gap-2 text-royal-700 font-bold text-sm">
                        <i data-lucide="arrow-right-left" class="w-5 h-5"></i>
                        <span>Transfer Physical IAR Custody</span>
                    </div>
                    <button type="button" @click="handoffModal = false" class="text-slate-400 hover:text-slate-600">
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>

                <div class="my-4 text-xs space-y-3">
                    <div class="p-3 bg-blue-50 border border-blue-200 rounded-lg space-y-0.5">
                        <div>
                            <span class="text-slate-500 font-semibold">Document:</span>
                            <span class="font-mono font-bold text-royal-800 ml-1" x-text="selectedDoc?.iar_number"></span>
                        </div>
                        <div class="text-[11px] text-slate-600" x-text="(selectedDoc?.school_name || '') + (selectedDoc?.school_code ? ' (ID: ' + selectedDoc.school_code + ')' : '')"></div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-600 mb-1">New Custody Stage:</label>
                        <select x-model="transferForm.status" class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs font-semibold">
                            <option value="Signed at School">Stage 1: Signed at School (Wet-Ink)</option>
                            <option value="In-Transit">Stage 2: In-Transit (Driver Pouch / Transit)</option>
                            <option value="Received at Warehouse">Stage 3: Received at Warehouse (Tiguman / Cebu Vault)</option>
                            <option value="Submitted to DepEd">Stage 4: Submitted to DepEd (Cleared for Billing)</option>
                        </select>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-600 mb-1">New Document Holder / Custodian:</label>
                        <input type="text" x-model="transferForm.current_holder_name"
                               placeholder="e.g. Stephen Sumampong (Tiguman Hub) or DepEd Accounting Unit"
                               class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs" />
                    </div>

                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Receiving Physical Location:</label>
                        <input type="text" x-model="transferForm.current_location"
                               placeholder="e.g. Brgy. Tiguman Vault / Cebu HQ / DepEd Division Office"
                               class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs" />
                    </div>

                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Document Physical Condition:</label>
                        <select x-model="transferForm.inspection_status" class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs">
                            <option value="Complete Wet-Ink">Complete Wet-Ink (Pristine, signed copies)</option>
                            <option value="Minor Crease">Minor Crease / Intact</option>
                            <option value="Damaged">Damaged (Requires Re-Verification)</option>
                        </select>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Handoff Remarks / Security Bag Tag:</label>
                        <textarea x-model="transferForm.remarks" placeholder="e.g. Verified wet-ink signatures at Tiguman Staging Hub..." rows="2"
                                  class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs"></textarea>
                    </div>

                    <div x-show="selectedDoc?.remarks" class="p-2.5 bg-slate-50 border border-slate-200 rounded-lg max-h-28 overflow-y-auto">
                        <div class="text-[10px] font-black uppercase text-slate-500 mb-1">Previous Custody Trail</div>
                        <div class="text-[10px] font-mono text-slate-600 whitespace-pre-line" x-text="selectedDoc?.remarks"></div>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="handoffModal = false" class="px-3 py-1.5 bg-slate-100 text-slate-700 font-bold text-xs rounded-lg">Cancel</button>
                    <button type="button" @click="saveHandoff()" :disabled="saving"
                            class="px-4 py-1.5 bg-royal-600 hover:bg-royal-700 disabled:opacity-50 text-white font-bold text-xs rounded-lg shadow-sm">
                        <span x-text="saving ? 'Saving...' : 'Confirm Handoff'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL 2: Log New Physical IAR / PTR / DR Record -->
    <div x-show="newModal" x-cloak class="relative z-50">
        <div x-show="newModal" x-transition.opacity class="fixed inset-0 bg-slate-900/40" @click="newModal = false"></div>
        <div class="fixed inset-0 flex items-center justify-center p-4">
            <div x-show="newModal" x-transition class="w-full max-w-lg bg-white rounded-xl shadow-2xl p-6 border border-slate-200 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <div class="flex items-center gap-2 text-royal-700 font-bold text-sm">
                        <i data-lucide="file-plus-2" class="w-5 h-5"></i>
                        <span>Log Physical IAR / PTR / DR Document</span>
                    </div>
                    <button type="button" @click="newModal = false" class="text-slate-400 hover:text-slate-600">
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>

                <div class="my-4 text-xs space-y-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Beneficiary School (Active Contract) <span class="text-rose-600">*</span></label>
                        <select x-model="newForm.school_db_id" class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs font-semibold">
                            <option value="">— Select School —</option>
                            <template x-for="sc in schools" :key="sc.id">
                                <option :value="String(sc.id)" x-text="sc.school_id + ' — ' + sc.school_name + ' (' + sc.region + ')'"></option>
                            </template>
                        </select>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">IAR / PTR Control Number</label>
                            <input type="text" x-model="newForm.iar_number" placeholder="Auto-generated if blank"
                                   class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs font-mono" />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Physical Barcode Tag</label>
                            <input type="text" x-model="newForm.physical_barcode" placeholder="Auto-generated if blank"
                                   class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs font-mono" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Custody Stage</label>
                            <select x-model="newForm.status" class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs font-semibold">
                                <option value="Signed at School">Stage 1: Signed at School</option>
                                <option value="In-Transit">Stage 2: In-Transit</option>
                                <option value="Received at Warehouse">Stage 3: Received at Warehouse</option>
                                <option value="Submitted to DepEd">Stage 4: Submitted to DepEd</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Physical Condition</label>
                            <select x-model="newForm.inspection_status" class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs">
                                <option value="Complete Wet-Ink">Complete Wet-Ink</option>
                                <option value="Minor Crease">Minor Crease / Intact</option>
                                <option value="Damaged">Damaged (Needs Review)</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Current Holder</label>
                            <input type="text" x-model="newForm.current_holder_name" placeholder="e.g. Driver / Warehouse Supervisor"
                                   class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs" />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Current Physical Location</label>
                            <input type="text" x-model="newForm.current_location" placeholder="e.g. Brgy. Tiguman Staging Hub"
                                   class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs" />
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-600 mb-1">School Custodian / Principal Signatory</label>
                        <input type="text" x-model="newForm.custodian_name" placeholder="e.g. Principal / Property Custodian Name"
                               class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs" />
                    </div>

                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Handoff Remarks</label>
                        <textarea x-model="newForm.remarks" rows="2" placeholder="Optional packet notes (e.g., 8 copies signed with PTR & DR attached)..."
                                  class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs"></textarea>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="newModal = false" class="px-3 py-1.5 bg-slate-100 text-slate-700 font-bold text-xs rounded-lg">Cancel</button>
                    <button type="button" @click="createDocument()" :disabled="saving"
                            class="px-4 py-1.5 bg-royal-600 hover:bg-royal-700 disabled:opacity-50 text-white font-bold text-xs rounded-lg shadow-sm">
                        <span x-text="saving ? 'Saving...' : 'Save IAR Record'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

</div>

<script>
function iarCustodyApp() {
    return {
        loading: true,
        saving: false,
        project: null,
        counts: { total: 0, signed: 0, in_transit: 0, warehouse: 0, submitted: 0 },
        documents: [],
        schools: [],
        searchQuery: '',
        statusFilter: 'all',
        toast: '',
        errorMsg: '',

        handoffModal: false,
        selectedDoc: null,
        transferForm: {
            status: 'Received at Warehouse',
            current_holder_name: '',
            current_location: 'Brgy. Tiguman, Digos City Staging Hub',
            inspection_status: 'Complete Wet-Ink',
            remarks: ''
        },

        newModal: false,
        newForm: {
            school_db_id: '',
            iar_number: '',
            physical_barcode: '',
            status: 'Signed at School',
            inspection_status: 'Complete Wet-Ink',
            current_holder_name: '',
            current_location: 'Brgy. Tiguman, Digos City Staging Hub',
            custodian_name: '',
            remarks: ''
        },

        async init() {
            await this.loadDocuments();
            this.$nextTick(() => lucide.createIcons());
        },

        async loadDocuments() {
            this.loading = true;
            this.errorMsg = '';
            try {
                const params = new URLSearchParams();
                if (this.searchQuery.trim()) params.set('q', this.searchQuery.trim());
                if (this.statusFilter && this.statusFilter !== 'all') params.set('status', this.statusFilter);
                const res = await fetch('/api/v1/iar-documents?' + params.toString(), { credentials: 'same-origin' });
                const data = await res.json();
                if (!res.ok) {
                    this.errorMsg = data.error || 'Unable to load physical IAR custody records.';
                    return;
                }
                this.project = data.project || null;
                this.counts = data.counts || { total: 0, signed: 0, in_transit: 0, warehouse: 0, submitted: 0 };
                this.documents = data.documents || [];
                this.schools = data.schools || [];
            } catch (err) {
                this.errorMsg = err?.message || 'Network error while loading IAR custody records.';
            } finally {
                this.loading = false;
                this.$nextTick(() => lucide.createIcons());
            }
        },

        toggleStageFilter(stage) {
            this.statusFilter = (this.statusFilter === stage) ? 'all' : stage;
            this.loadDocuments();
        },

        stageBadgeClass(st) {
            if (st === 'Submitted to DepEd') return 'bg-emerald-100 text-emerald-800';
            if (st === 'Received at Warehouse') return 'bg-purple-100 text-purple-800';
            if (st === 'In-Transit' || st === 'In-Transit Custody') return 'bg-amber-100 text-amber-800';
            return 'bg-blue-100 text-blue-800';
        },

        latestRemarkLine(remarks) {
            if (!remarks) return '';
            return String(remarks).split('\n')[0] || '';
        },

        openHandoff(doc) {
            this.selectedDoc = doc;
            const nextStageMap = {
                'Signed at School': 'In-Transit',
                'In-Transit': 'Received at Warehouse',
                'In-Transit Custody': 'Received at Warehouse',
                'Received at Warehouse': 'Submitted to DepEd',
                'Submitted to DepEd': 'Submitted to DepEd'
            };
            const nextStage = nextStageMap[doc.status] || 'Received at Warehouse';
            const defaultLoc = nextStage === 'Submitted to DepEd'
                ? 'DepEd Division Accounting Office'
                : (nextStage === 'Received at Warehouse' ? 'Cebu Central Warehouse Vault' : (doc.current_location || 'Driver Document Pouch'));

            this.transferForm = {
                status: nextStage,
                current_holder_name: doc.current_holder_name || '',
                current_location: defaultLoc,
                inspection_status: doc.inspection_status || 'Complete Wet-Ink',
                remarks: ''
            };
            this.handoffModal = true;
            this.$nextTick(() => lucide.createIcons());
        },

        async saveHandoff() {
            if (!this.selectedDoc) return;
            this.saving = true;
            this.errorMsg = '';
            try {
                const res = await fetch(`/api/v1/iar-documents/${this.selectedDoc.id}`, {
                    method: 'PATCH',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'same-origin',
                    body: JSON.stringify(this.transferForm)
                });
                const data = await res.json();
                if (!res.ok) {
                    this.errorMsg = data.error || 'Failed to update IAR custody.';
                    return;
                }
                this.handoffModal = false;
                this.toast = `Custody Transfer Saved — ${this.selectedDoc.iar_number} is now "${this.transferForm.status}".`;
                await this.loadDocuments();
            } catch (err) {
                this.errorMsg = err?.message || 'Network error while saving custody handoff.';
            } finally {
                this.saving = false;
            }
        },

        openNewModal() {
            this.newForm = {
                school_db_id: this.schools[0]?.id ? String(this.schools[0].id) : '',
                iar_number: '',
                physical_barcode: '',
                status: 'Signed at School',
                inspection_status: 'Complete Wet-Ink',
                current_holder_name: '',
                current_location: 'Brgy. Tiguman, Digos City Staging Hub',
                custodian_name: '',
                remarks: ''
            };
            this.newModal = true;
            this.$nextTick(() => lucide.createIcons());
        },

        async createDocument() {
            if (!this.newForm.school_db_id) {
                this.errorMsg = 'Please select a beneficiary school first.';
                return;
            }
            this.saving = true;
            this.errorMsg = '';
            try {
                const res = await fetch('/api/v1/iar-documents', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'same-origin',
                    body: JSON.stringify(this.newForm)
                });
                const data = await res.json();
                if (!res.ok) {
                    this.errorMsg = data.error || 'Failed to log IAR document.';
                    return;
                }
                this.newModal = false;
                this.toast = `Logged Physical IAR ${data.document?.iar_number || ''} (${data.document?.status || 'Saved'}).`;
                await this.loadDocuments();
            } catch (err) {
                this.errorMsg = err?.message || 'Network error while logging IAR document.';
            } finally {
                this.saving = false;
            }
        }
    };
}
</script>
@endsection
