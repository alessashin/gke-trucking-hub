@extends('layouts.admin')

@section('title', 'Shipments & School Deliveries')
@section('page_title', 'Deliveries & Shipments Management')

@section('content')
<div class="space-y-6" x-data="shipmentsApp()" x-init="init()">

    <!-- Filter banner when viewing a specific driver -->
    <div x-show="driverFilterId" x-cloak class="p-4 bg-royal-900 text-white rounded-xl flex items-center justify-between text-xs shadow-sm">
        <div>
            <span class="font-bold text-blue-200">Filtered by Driver:</span>
            <strong class="ml-1 text-sm" x-text="filteredDriverName || ('Driver #' + driverFilterId)"></strong>
        </div>
        <div class="flex items-center gap-2">
            <a :href="'/drivers/' + driverFilterId + '/shipments'" class="px-3 py-1.5 bg-emerald-500 text-slate-950 font-black rounded-lg">Open Driver School Manifest &rarr;</a>
            <a href="/shipments" class="px-3 py-1.5 bg-white/15 hover:bg-white/25 rounded-lg font-bold">Clear Filter</a>
        </div>
    </div>

    <div x-show="toast" x-cloak class="p-3 bg-emerald-50 border border-emerald-300 text-emerald-900 rounded-xl text-xs font-bold flex items-center justify-between">
        <span x-text="toast"></span>
        <button @click="toast = ''">&times;</button>
    </div>

    <!-- Top KPI Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="p-2 bg-blue-50 text-blue-600 rounded-lg inline-flex mb-1"><i data-lucide="package" class="w-5 h-5"></i></div>
            <div class="text-2xl font-black text-slate-800" x-text="shipments.length">0</div>
            <p class="text-xs font-semibold text-slate-500">Total Shipments</p>
        </div>
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="p-2 bg-emerald-50 text-emerald-600 rounded-lg inline-flex mb-1"><i data-lucide="check-circle" class="w-5 h-5"></i></div>
            <div class="text-2xl font-black text-emerald-700" x-text="shipments.filter(s => s.status === 'Completed' || s.status === 'Delivered').length">0</div>
            <p class="text-xs font-semibold text-slate-500">Delivered &amp; Verified</p>
        </div>
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="p-2 bg-blue-50 text-blue-600 rounded-lg inline-flex mb-1"><i data-lucide="truck" class="w-5 h-5"></i></div>
            <div class="text-2xl font-black text-blue-700" x-text="shipments.filter(s => s.status === 'In-Transit').length">0</div>
            <p class="text-xs font-semibold text-slate-500">In Transit on Route</p>
        </div>
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="p-2 bg-rose-50 text-rose-600 rounded-lg inline-flex mb-1"><i data-lucide="alert-triangle" class="w-5 h-5"></i></div>
            <div class="text-2xl font-black text-rose-700" x-text="shipments.filter(s => s.status === 'Delayed').length">0</div>
            <p class="text-xs font-semibold text-slate-500">Delayed / Alert</p>
        </div>
    </div>

    <!-- Filter & Search Toolbar -->
    <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80 space-y-3">
        <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 pb-3 text-xs font-bold">
            <button @click="activeTab = 'all'" :class="activeTab === 'all' ? 'text-royal-600 border-b-2 border-royal-600 pb-1' : 'text-slate-500'">
                All Shipments (<span x-text="shipments.length"></span>)
            </button>
            <button @click="activeTab = 'In-Transit'" :class="activeTab === 'In-Transit' ? 'text-royal-600 border-b-2 border-royal-600 pb-1' : 'text-slate-500'">
                In-Transit
            </button>
            <button @click="activeTab = 'Completed'" :class="activeTab === 'Completed' ? 'text-royal-600 border-b-2 border-royal-600 pb-1' : 'text-slate-500'">
                Delivered / Completed
            </button>
            <button @click="activeTab = 'Delayed'" :class="activeTab === 'Delayed' ? 'text-royal-600 border-b-2 border-royal-600 pb-1' : 'text-slate-500'">
                Delayed
            </button>
        </div>

        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 text-xs">
            <div class="flex flex-1 items-center gap-2">
                <div class="relative flex-1 max-w-sm">
                    <i data-lucide="search" class="absolute w-4 h-4 -translate-y-1/2 left-3 top-1/2 text-slate-400"></i>
                    <input type="text" x-model="searchQuery" placeholder="Search tracking #, batch, driver, plate, region..."
                           class="w-full py-1.5 pl-9 pr-3 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500" />
                </div>
            </div>

            <div class="flex items-center gap-2">
                <a href="/api/v1/excel/export" class="flex items-center gap-1.5 px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg transition">
                    <i data-lucide="download" class="w-3.5 h-3.5"></i>
                    <span>Export Excel</span>
                </a>
                <button @click="openNewShipmentModal()" class="flex items-center gap-1.5 px-4 py-2 bg-royal-600 hover:bg-royal-700 text-white font-bold rounded-lg transition shadow-sm">
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    <span>+ New Shipment</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Shipments Table -->
    <div class="bg-white rounded-xl shadow-xs border border-slate-200/80 overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between">
            <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Active DepEd Shipments (<span x-text="filteredShipments.length"></span>)</h3>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="text-slate-400 uppercase tracking-wider bg-slate-50 border-b border-slate-100 text-[10px]">
                    <tr>
                        <th class="py-3 px-4">Tracking # / Batch</th>
                        <th class="py-3 px-4">Region &amp; Origin Hub</th>
                        <th class="py-3 px-4">Contract &amp; Lots</th>
                        <th class="py-3 px-4">Driver &amp; Vehicle</th>
                        <th class="py-3 px-4">Schools / Cartons</th>
                        <th class="py-3 px-4">Dispatch &bull; ETA</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-for="s in filteredShipments" :key="s.id">
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="py-3 px-4">
                                <div class="font-bold text-royal-700 font-mono" x-text="s.tracking_number"></div>
                                <div class="text-[10px] text-slate-400 font-mono" x-text="s.batch_number"></div>
                            </td>
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 bg-royal-50 text-royal-800 rounded font-bold text-[10px]" x-text="s.region || 'All Regions'"></span>
                                <div class="text-[11px] text-slate-600 mt-0.5" x-text="s.origin_hub"></div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-bold text-amber-800" x-text="s.lot_no"></div>
                                <div class="text-[10px] font-mono text-slate-500 truncate max-w-[180px]" x-text="s.contract_no"></div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-bold text-slate-900" x-text="s.driver_name"></div>
                                <div class="text-[11px] text-slate-500 font-mono" x-text="s.vehicle_plate"></div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-bold text-slate-800" x-text="(s.school_count || 0) + ' School(s)'"></div>
                                <div class="text-[10px] text-slate-500 font-mono" x-text="(s.total_cartons || 0) + ' cartons'"></div>
                            </td>
                            <td class="py-3 px-4 font-mono text-[11px]">
                                <div class="font-semibold text-slate-800" x-text="s.dispatch_date"></div>
                                <div class="text-slate-400" x-text="'ETA: ' + s.estimated_completion"></div>
                            </td>
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 text-[10px] font-bold rounded-full text-white"
                                      :style="'background:' + statusHex(s.status)"
                                      x-text="'● ' + s.status"></span>
                                <template x-if="s.latest_delay">
                                    <div class="mt-1.5 max-w-[210px]">
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-amber-100 border border-amber-300 text-amber-950 font-black text-[9px]"
                                              :title="(s.latest_delay.notes || '') + ' (' + (s.latest_delay.reported_at || '').slice(0, 16).replace('T', ' ') + ')'"
                                              x-text="(s.latest_delay.icon || '⚠️') + ' ' + s.latest_delay.category"></span>
                                        <div x-show="s.latest_delay.notes"
                                             class="text-[10px] text-rose-700 font-semibold truncate mt-0.5"
                                             x-text="s.latest_delay.notes"></div>
                                    </div>
                                </template>
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
                                <a x-show="s.driver_id" :href="'/drivers/' + s.driver_id + '/shipments'"
                                   class="px-2 py-1 bg-royal-50 hover:bg-royal-100 text-royal-800 rounded font-bold text-[10px]">Manifest</a>
                                <a :href="s.vehicle_id ? ('/tracking?vehicle=' + s.vehicle_id) : '/tracking'"
                                   class="px-2 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded font-bold text-[10px]">Track</a>
                                <a href="/pod-audit" class="px-2 py-1 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 rounded font-bold text-[10px]">POD</a>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    <!-- MODAL: + NEW SHIPMENT (Creates Shipment & Assigns Driver, Vehicle, Region & Target DepEd Schools) -->
    <div x-show="newModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/55 backdrop-blur-xs">
        <div class="w-full max-w-3xl bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden max-h-[90vh] flex flex-col">
            <div class="px-6 py-4 bg-royal-sidebar text-white flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i data-lucide="package-plus" class="w-5 h-5 text-emerald-300"></i>
                    <h3 class="text-sm font-bold">Create New DepEd Shipment &amp; Assign Schools</h3>
                </div>
                <button @click="newModalOpen = false" class="text-blue-200 hover:text-white text-lg">&times;</button>
            </div>

            <form @submit.prevent="submitShipment()" class="p-6 overflow-y-auto flex-1 space-y-4 text-xs">
                <div x-show="formError" x-cloak class="p-2.5 bg-rose-50 border border-rose-200 text-rose-700 rounded-lg font-bold" x-text="formError"></div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Tracking Number *</label>
                        <input type="text" x-model="form.tracking_number" required class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono font-bold">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Batch Number *</label>
                        <input type="text" x-model="form.batch_number" required class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Region *</label>
                        <select x-model="form.region" @change="searchSchools()" required class="w-full px-3 py-2 border border-slate-300 rounded-lg font-semibold">
                            <option value="All Regions">All Regions</option>
                            <template x-for="reg in regions" :key="reg">
                                <option :value="reg" x-text="reg"></option>
                            </template>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Assign Field Driver *</label>
                        <select x-model="form.driver_id" required @change="autoPickVehicle()" class="w-full px-3 py-2 border border-slate-300 rounded-lg font-semibold">
                            <option value="">Select Driver...</option>
                            <template x-for="d in drivers" :key="d.id">
                                <option :value="d.id" x-text="d.name + ' (' + (d.assigned_region || 'All') + ')'"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Assign Fleet Vehicle *</label>
                        <select x-model="form.vehicle_id" required class="w-full px-3 py-2 border border-slate-300 rounded-lg font-semibold">
                            <option value="">Select Vehicle...</option>
                            <template x-for="v in vehicles" :key="v.id">
                                <option :value="v.id" x-text="v.truck_code + ' • ' + v.plate_number + ' (' + v.vehicle_type + ')'"></option>
                            </template>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Origin Hub *</label>
                        <input type="text" x-model="form.origin_hub" required class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Dispatch Date *</label>
                        <input type="date" x-model="form.dispatch_date" required class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Est. Completion *</label>
                        <input type="date" x-model="form.estimated_completion" required class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono">
                    </div>
                </div>

                <!-- Target DepEd Schools Picker -->
                <div class="border border-slate-200 rounded-xl overflow-hidden">
                    <div class="p-3 bg-slate-50 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <span class="font-black uppercase text-[10px] tracking-wider text-royal-800">
                            Select Target DepEd Schools (<span x-text="form.school_ids.length"></span> selected)
                        </span>
                        <input type="text" x-model="schoolSearch" @input.debounce.250ms="searchSchools()"
                               placeholder="Search School ID or Name in region..."
                               class="px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs w-64">
                    </div>
                    <div class="max-h-44 overflow-y-auto divide-y divide-slate-100">
                        <template x-for="sc in candidateSchools" :key="sc.id">
                            <label class="p-2.5 flex items-center justify-between gap-2 hover:bg-blue-50 cursor-pointer">
                                <div class="flex items-center gap-2 min-w-0">
                                    <input type="checkbox" :value="sc.id" x-model="form.school_ids" class="w-4 h-4 rounded text-royal-600">
                                    <div class="min-w-0">
                                        <span class="font-mono font-bold text-royal-700 mr-1" x-text="sc.school_id"></span>
                                        <span class="font-bold text-slate-900" x-text="sc.school_name"></span>
                                        <span class="block text-[10px] text-slate-500" x-text="sc.municipality + ', ' + sc.division"></span>
                                    </div>
                                </div>
                                <span class="text-[10px] font-mono font-bold text-amber-800 flex-shrink-0" x-text="(sc.total_cartons || 27) + ' ctns'"></span>
                            </label>
                        </template>
                    </div>
                </div>

                <div class="pt-3 border-t flex justify-end gap-2">
                    <button type="button" @click="newModalOpen = false" class="px-4 py-2 bg-slate-100 rounded-lg font-bold text-slate-700">Cancel</button>
                    <button type="submit" :disabled="saving" class="px-5 py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-lg font-bold shadow-xs">
                        <span x-text="saving ? 'Creating Shipment...' : 'Create & Dispatch Shipment'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>

<script>
function shipmentsApp() {
    return {
        activeProject: window.__GKE_PROJECT__ || null,
        regions: [],
        shipments: [],
        drivers: [],
        vehicles: [],
        activeTab: 'all',
        searchQuery: '',
        driverFilterId: '',
        filteredDriverName: '',
        newModalOpen: false,
        saving: false,
        formError: '',
        toast: '',
        schoolSearch: '',
        candidateSchools: [],
        form: {
            tracking_number: '',
            batch_number: '',
            contract_no: (window.__GKE_PROJECT__?.contract_no) || '',
            lot_no: (window.__GKE_PROJECT__?.cargo_type) || 'LOT NO. 2, 9 & 11',
            region: 'All Regions',
            driver_id: '',
            vehicle_id: '',
            origin_hub: 'GKE Cebu Central Logistics Hub',
            dispatch_date: new Date().toISOString().slice(0, 10),
            estimated_completion: new Date(Date.now() + 2 * 86400000).toISOString().slice(0, 10),
            remarks: '',
            school_ids: []
        },

        statusHex(st) {
            const s = String(st || '').toLowerCase();
            if (s === 'done' || s === 'delivered' || s === 'completed') return '#16a34a';
            if (s === 'in-transit' || s === 'en route') return '#2563eb';
            if (s === 'delayed' || s === 'rejected') return '#dc2626';
            return '#d97706';
        },

        get filteredShipments() {
            const q = this.searchQuery.toLowerCase().trim();
            return this.shipments.filter(s => {
                if (this.activeTab !== 'all') {
                    if (this.activeTab === 'Completed' && !['Completed', 'Delivered', 'Done'].includes(s.status)) return false;
                    if (this.activeTab !== 'Completed' && s.status !== this.activeTab) return false;
                }
                if (!q) return true;
                return (s.tracking_number || '').toLowerCase().includes(q)
                    || (s.batch_number || '').toLowerCase().includes(q)
                    || (s.driver_name || '').toLowerCase().includes(q)
                    || (s.vehicle_plate || '').toLowerCase().includes(q)
                    || (s.region || '').toLowerCase().includes(q);
            });
        },

        async init() {
            const urlP = new URLSearchParams(window.location.search);
            this.driverFilterId = urlP.get('driver_id') || '';
            await Promise.all([this.loadRegions(), this.loadShipments(), this.loadDrivers(), this.loadVehicles()]);
            if (this.driverFilterId) {
                const match = this.drivers.find(d => String(d.id) === String(this.driverFilterId));
                if (match) this.filteredDriverName = match.name;
            }
            if (window.location.pathname === '/shipments/create' || urlP.get('new') === '1') {
                this.openNewShipmentModal();
            }
            this.$nextTick(() => lucide.createIcons());
        },
        async loadRegions() {
            const res = await fetch('/api/v1/regions');
            if (res.ok) {
                const data = await res.json();
                this.regions = data.regions || [];
                if (data.project) this.activeProject = data.project;
            }
        },
        async loadShipments() {
            const q = this.driverFilterId ? '?driver_id=' + encodeURIComponent(this.driverFilterId) : '';
            const res = await fetch('/api/v1/shipments' + q);
            if (res.ok) {
                const data = await res.json();
                this.shipments = data.shipments || [];
            }
        },
        async loadDrivers() {
            const res = await fetch('/api/v1/drivers');
            if (res.ok) this.drivers = (await res.json()).drivers || [];
        },
        async loadVehicles() {
            const res = await fetch('/api/v1/vehicles');
            if (res.ok) this.vehicles = (await res.json()).vehicles || [];
        },
        openNewShipmentModal() {
            const rand = Math.floor(1000 + Math.random() * 9000);
            const code = this.activeProject?.code || 'GKE';
            this.form = {
                tracking_number: `GKE-${code}-${rand}`,
                batch_number: `${code}-BATCH-${rand}`,
                contract_no: this.activeProject?.contract_no || '2025-BLR4(001)-BVI-CB002-C171, C173 & C174',
                lot_no: this.activeProject?.cargo_type || 'LOT NO. 2, 9 & 11',
                region: this.regions[0] || 'All Regions',
                driver_id: this.drivers[0]?.id ? String(this.drivers[0].id) : '',
                vehicle_id: this.vehicles[0]?.id ? String(this.vehicles[0].id) : '',
                origin_hub: 'GKE Cebu Central Logistics Hub',
                dispatch_date: new Date().toISOString().slice(0, 10),
                estimated_completion: new Date(Date.now() + 2 * 86400000).toISOString().slice(0, 10),
                remarks: '',
                school_ids: []
            };
            this.formError = '';
            this.newModalOpen = true;
            this.searchSchools();
            this.$nextTick(() => lucide.createIcons());
        },
        autoPickVehicle() {
            const d = this.drivers.find(x => String(x.id) === String(this.form.driver_id));
            if (d?.assigned_vehicle_id) this.form.vehicle_id = String(d.assigned_vehicle_id);
            if (d?.assigned_region && d.assigned_region !== 'All Regions') {
                this.form.region = d.assigned_region;
                this.searchSchools();
            }
        },
        async searchSchools() {
            const p = new URLSearchParams({ q: this.schoolSearch, region: this.form.region, limit: 30 });
            const res = await fetch('/api/v1/schools?' + p.toString());
            if (res.ok) this.candidateSchools = (await res.json()).schools || [];
        },
        async submitShipment() {
            this.saving = true;
            this.formError = '';
            try {
                const res = await fetch('/api/v1/shipments', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        ...this.form,
                        driver_id: Number(this.form.driver_id),
                        vehicle_id: Number(this.form.vehicle_id),
                        school_ids: this.form.school_ids.map(Number)
                    })
                });
                const data = await res.json();
                if (!res.ok) {
                    this.formError = data.error || 'Failed to create shipment.';
                    return;
                }
                this.newModalOpen = false;
                await this.loadShipments();
                this.toast = `Shipment ${this.form.tracking_number} created and dispatched with ${this.form.school_ids.length} assigned school(s)!`;
                setTimeout(() => this.toast = '', 5000);
            } finally {
                this.saving = false;
            }
        }
    };
}
</script>
@endsection
