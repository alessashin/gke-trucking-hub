@extends('layouts.admin')

@section('title', 'Fleet Vehicles')
@section('page_title', 'Fleet Vehicles Management')

@section('content')
<div class="space-y-6" x-data="fleetVehiclesApp()" x-init="init()">

    <!-- Top Header + Add Vehicle Button -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-5 bg-white rounded-xl shadow-xs border border-slate-200/80">
        <div>
            <h3 class="text-base font-black text-slate-900">GKE Fleet Vehicles</h3>
            <p class="text-xs text-slate-500 mt-0.5">View and manage delivery trucks, assigned drivers, and operational status.</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="/maintenance" class="flex items-center gap-1.5 px-3.5 py-2 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 rounded-xl text-xs font-bold transition">
                <i data-lucide="wrench" class="w-4 h-4"></i>
                <span>Maintenance Desk</span>
            </a>
            <button @click="openAddModal()" class="flex items-center gap-1.5 px-4 py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-xl text-xs font-bold shadow-sm transition">
                <i data-lucide="plus-circle" class="w-4 h-4"></i>
                <span>+ Add Vehicle</span>
            </button>
        </div>
    </div>

    <!-- Top KPI Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <div class="p-2 bg-blue-50 text-blue-600 rounded-lg"><i data-lucide="truck" class="w-5 h-5"></i></div>
            </div>
            <div class="text-2xl font-black text-slate-800" x-text="vehicles.length">0</div>
            <p class="text-xs font-semibold text-slate-500">Total Fleet</p>
        </div>

        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <div class="p-2 bg-emerald-50 text-emerald-600 rounded-lg"><i data-lucide="check-circle" class="w-5 h-5"></i></div>
            </div>
            <div class="text-2xl font-black text-emerald-700" x-text="vehicles.filter(v => v.status === 'Active').length">0</div>
            <p class="text-xs font-semibold text-slate-500">Active / On Road</p>
        </div>

        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <div class="p-2 bg-amber-50 text-amber-600 rounded-lg"><i data-lucide="clock" class="w-5 h-5"></i></div>
            </div>
            <div class="text-2xl font-black text-amber-700" x-text="vehicles.filter(v => v.status === 'Loading / Idle').length">0</div>
            <p class="text-xs font-semibold text-slate-500">Loading / Idle</p>
        </div>

        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <div class="p-2 bg-rose-50 text-rose-600 rounded-lg"><i data-lucide="alert-triangle" class="w-5 h-5"></i></div>
            </div>
            <div class="text-2xl font-black text-rose-700" x-text="vehicles.filter(v => v.status === 'Needs Attention' || v.status === 'In Maintenance').length">0</div>
            <p class="text-xs font-semibold text-slate-500">Needs Attention / Maint.</p>
        </div>
    </div>

    <!-- Filter Tabs -->
    <div class="flex flex-wrap items-center gap-2 text-xs">
        <template x-for="f in ['All', 'Active', 'Loading / Idle', 'Needs Attention', 'In Maintenance']" :key="f">
            <button @click="statusTab = f"
                    class="px-3.5 py-1.5 rounded-lg font-bold transition"
                    :class="statusTab === f ? 'bg-royal-700 text-white shadow-xs' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-100'"
                    x-text="f"></button>
        </template>
    </div>

    <!-- Vehicles Cards Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
        <template x-for="v in filteredVehicles" :key="v.id">
            <div class="bg-white rounded-xl shadow-xs overflow-hidden flex flex-col justify-between transition hover:shadow-md"
                 :class="v.status === 'Needs Attention' ? 'border-2 border-rose-300' : 'border border-slate-200/80'">
                <div class="p-4 bg-royal-sidebar text-white">
                    <div class="flex items-center justify-between gap-2 mb-1">
                        <div class="flex items-center gap-2 min-w-0">
                            <i data-lucide="truck" class="w-4 h-4 flex-shrink-0" :class="v.status === 'Needs Attention' ? 'text-rose-400' : 'text-sky-300'"></i>
                            <span class="font-bold text-sm truncate" x-text="v.plate_number"></span>
                        </div>
                        <span class="px-1.5 py-0.5 text-[9px] font-bold rounded border flex-shrink-0"
                              :class="{
                                  'text-emerald-300 bg-emerald-950/60 border-emerald-500/30': v.status === 'Active',
                                  'text-amber-300 bg-amber-950/60 border-amber-500/30': v.status === 'Loading / Idle',
                                  'text-rose-300 bg-rose-950/60 border-rose-500/30': v.status === 'Needs Attention' || v.status === 'In Maintenance'
                              }"
                              x-text="'● ' + v.status"></span>
                    </div>
                    <p class="text-[11px] text-blue-200 truncate" x-text="v.truck_code"></p>
                </div>

                <div class="p-4 space-y-2.5 text-xs">
                    <div class="flex justify-between gap-2 text-slate-600">
                        <span>Vehicle Type:</span>
                        <span class="font-semibold text-slate-800 text-right" x-text="v.vehicle_type || '—'"></span>
                    </div>
                    <div class="flex justify-between gap-2 text-slate-600">
                        <span>Model:</span>
                        <span class="font-semibold text-slate-800 text-right truncate max-w-[160px]" x-text="v.truck_model || '—'"></span>
                    </div>
                    <div class="flex justify-between gap-2 text-slate-600">
                        <span>Assigned Driver:</span>
                        <span class="font-bold text-slate-900 text-right truncate max-w-[160px]" x-text="v.assigned_driver_name || 'Unassigned'"></span>
                    </div>
                    <div class="flex justify-between items-center gap-2 text-slate-600 pt-1 border-t border-slate-100">
                        <span>Operational Status:</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                              :class="{
                                  'bg-emerald-100 text-emerald-800': v.status === 'Active',
                                  'bg-amber-100 text-amber-800': v.status === 'Loading / Idle',
                                  'bg-rose-100 text-rose-800': v.status === 'Needs Attention' || v.status === 'In Maintenance'
                              }"
                              x-text="v.status"></span>
                    </div>
                </div>

                <div class="p-3 bg-slate-50 border-t border-slate-100 flex gap-2">
                    <a :href="'/tracking?vehicle=' + v.id"
                       class="flex-1 text-center py-1.5 bg-royal-600 hover:bg-royal-700 text-white rounded-lg text-xs font-bold transition">
                        Track
                    </a>
                    <a :href="'/maintenance?vehicle=' + v.id"
                       class="flex-1 text-center py-1.5 rounded-lg text-xs font-bold transition"
                       :class="v.status === 'Needs Attention'
                           ? 'bg-rose-600 hover:bg-rose-700 text-white'
                           : 'bg-white border border-slate-200 hover:bg-slate-100 text-slate-700'"
                       x-text="v.status === 'Needs Attention' ? 'Schedule Service' : 'Maintenance'"></a>
                </div>
            </div>
        </template>
    </div>

    <!-- MODAL: + ADD VEHICLE -->
    <div x-show="addModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/55 backdrop-blur-xs">
        <div class="w-full max-w-lg bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-6 py-4 bg-royal-sidebar text-white flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i data-lucide="truck" class="w-5 h-5 text-sky-300"></i>
                    <h3 class="text-sm font-bold">Add New Fleet Vehicle</h3>
                </div>
                <button @click="addModalOpen = false" class="text-blue-200 hover:text-white text-lg">&times;</button>
            </div>

            <form @submit.prevent="submitVehicle()" class="p-6 space-y-4 text-xs">
                <div x-show="formError" x-cloak class="p-2.5 bg-rose-50 border border-rose-200 text-rose-700 rounded-lg font-semibold" x-text="formError"></div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Truck Code *</label>
                        <input type="text" x-model="form.truck_code" required placeholder="e.g. TRK-009"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono uppercase">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Plate Number *</label>
                        <input type="text" x-model="form.plate_number" required placeholder="e.g. NGA 8821"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono uppercase">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Truck Model *</label>
                        <input type="text" x-model="form.truck_model" required placeholder="e.g. 2024 Isuzu Forward"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Vehicle Type *</label>
                        <select x-model="form.vehicle_type" class="w-full px-3 py-2 border border-slate-300 rounded-lg font-semibold">
                            <option value="Wing Van">Wing Van</option>
                            <option value="Closed Van">Closed Van</option>
                            <option value="Refrigerated Truck">Refrigerated Truck</option>
                            <option value="Flatbed Cargo Truck">Flatbed Cargo Truck</option>
                            <option value="6-Wheeler Forward">6-Wheeler Forward</option>
                            <option value="10-Wheeler Wing Van">10-Wheeler Wing Van</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Operational Status</label>
                        <select x-model="form.status" class="w-full px-3 py-2 border border-slate-300 rounded-lg font-semibold">
                            <option value="Active">Active</option>
                            <option value="Loading / Idle">Loading / Idle</option>
                            <option value="Needs Attention">Needs Attention</option>
                            <option value="In Maintenance">In Maintenance</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Assigned Driver (Optional)</label>
                        <select x-model="form.assigned_driver_id" class="w-full px-3 py-2 border border-slate-300 rounded-lg font-semibold">
                            <option value="">Unassigned</option>
                            <template x-for="d in drivers" :key="d.id">
                                <option :value="d.id" x-text="d.name + ' (' + (d.assigned_region || 'All') + ')'"></option>
                            </template>
                        </select>
                    </div>
                </div>

                <div class="pt-3 border-t flex justify-end gap-2">
                    <button type="button" @click="addModalOpen = false" class="px-4 py-2 bg-slate-100 rounded-lg font-bold text-slate-700">Cancel</button>
                    <button type="submit" :disabled="saving" class="px-5 py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-lg font-bold shadow-xs disabled:opacity-50">
                        <span x-text="saving ? 'Saving...' : 'Save Vehicle'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>

<script>
function fleetVehiclesApp() {
    return {
        vehicles: [],
        drivers: [],
        statusTab: 'All',
        addModalOpen: false,
        saving: false,
        formError: '',
        form: {
            truck_code: '',
            plate_number: '',
            truck_model: '',
            vehicle_type: 'Wing Van',
            status: 'Active',
            assigned_driver_id: ''
        },

        get filteredVehicles() {
            if (this.statusTab === 'All') return this.vehicles;
            return this.vehicles.filter(v => v.status === this.statusTab);
        },

        async init() {
            await Promise.all([this.loadVehicles(), this.loadDrivers()]);
            this.$nextTick(() => lucide.createIcons());
        },
        async loadVehicles() {
            const res = await fetch('/api/v1/vehicles');
            if (res.ok) {
                const data = await res.json();
                this.vehicles = data.vehicles || [];
                this.$nextTick(() => lucide.createIcons());
            }
        },
        async loadDrivers() {
            const res = await fetch('/api/v1/drivers');
            if (res.ok) {
                const data = await res.json();
                this.drivers = data.drivers || [];
            }
        },
        openAddModal() {
            const nextNum = String(this.vehicles.length + 1).padStart(3, '0');
            this.form = {
                truck_code: `TRK-${nextNum}`,
                plate_number: '',
                truck_model: '',
                vehicle_type: 'Wing Van',
                status: 'Active',
                assigned_driver_id: ''
            };
            this.formError = '';
            this.addModalOpen = true;
            this.$nextTick(() => lucide.createIcons());
        },
        async submitVehicle() {
            this.saving = true;
            this.formError = '';
            try {
                const res = await fetch('/api/v1/vehicles', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(this.form)
                });
                const data = await res.json();
                if (!res.ok) {
                    this.formError = data.error || 'Failed to add vehicle.';
                    return;
                }
                this.addModalOpen = false;
                await this.loadVehicles();
                window.gkeNotify?.(`Vehicle ${this.form.plate_number} (${this.form.vehicle_type}) added to fleet.`, 'success', 'Vehicle Saved');
            } finally {
                this.saving = false;
            }
        }
    };
}
</script>
@endsection
