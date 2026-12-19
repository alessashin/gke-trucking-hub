@extends('layouts.admin')

@section('title', 'Drivers & Field Personnel')
@section('page_title', 'Drivers & Field Personnel Management')

@section('content')
<div class="space-y-6" x-data="driversPageApp()" x-init="init()">

    <!-- Header Toolbar -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-5 bg-white rounded-xl shadow-xs border border-slate-200/80">
        <div>
            <h3 class="text-base font-black text-slate-900">GKE Field Drivers &amp; Route Assignments</h3>
            <p class="text-xs text-slate-500 mt-0.5">Add field drivers with PWA login credentials, assign trucks &amp; regions, and manage driver-specific school manifests.</p>
        </div>
        <div class="flex items-center gap-2">
            <select x-model="regionFilter" class="px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-700">
                <option value="">All Regions</option>
                <template x-for="reg in regions" :key="reg">
                    <option :value="reg" x-text="reg"></option>
                </template>
            </select>
            <button @click="openAddModal()" class="flex items-center gap-1.5 px-4 py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-xl text-xs font-bold shadow-sm transition">
                <i data-lucide="user-plus" class="w-4 h-4"></i>
                <span>+ Add Driver</span>
            </button>
        </div>
    </div>

    <div x-show="toast" x-cloak class="p-3 bg-emerald-50 border border-emerald-300 text-emerald-900 rounded-xl text-xs font-bold flex items-center justify-between">
        <span x-text="toast"></span>
        <button @click="toast = ''">&times;</button>
    </div>

    <!-- Top KPI Stats -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <div class="p-2 bg-blue-50 text-blue-600 rounded-lg"><i data-lucide="users" class="w-5 h-5"></i></div>
            </div>
            <div class="text-2xl font-black text-slate-800" x-text="drivers.length">0</div>
            <p class="text-xs font-semibold text-slate-500">Total Drivers</p>
        </div>

        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <div class="p-2 bg-emerald-50 text-emerald-600 rounded-lg"><i data-lucide="truck" class="w-5 h-5"></i></div>
            </div>
            <div class="text-2xl font-black text-emerald-700" x-text="drivers.filter(d => d.status === 'On-Trip').length">0</div>
            <p class="text-xs font-semibold text-slate-500">On Road / On-Trip</p>
        </div>

        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <div class="p-2 bg-amber-50 text-amber-600 rounded-lg"><i data-lucide="clock" class="w-5 h-5"></i></div>
            </div>
            <div class="text-2xl font-black text-amber-700" x-text="drivers.filter(d => d.status === 'Active').length">0</div>
            <p class="text-xs font-semibold text-slate-500">Available / Hub</p>
        </div>

        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <div class="p-2 bg-indigo-50 text-indigo-600 rounded-lg"><i data-lucide="school" class="w-5 h-5"></i></div>
            </div>
            <div class="text-2xl font-black text-indigo-800" x-text="drivers.reduce((s, d) => s + Number(d.assigned_schools_count || 0), 0)">0</div>
            <p class="text-xs font-semibold text-slate-500">Assigned School Stops</p>
        </div>
    </div>

    <!-- Compact Read-Only Driver Workload & Availability Table -->
    <div class="bg-white rounded-xl shadow-xs border border-slate-200/80 overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h4 class="text-xs font-black text-slate-900 uppercase tracking-wider flex items-center gap-1.5">
                    <i data-lucide="gauge" class="w-4 h-4 text-royal-600"></i>
                    <span>Driver Workload &amp; Availability Summary</span>
                </h4>
                <p class="text-[11px] text-slate-500 mt-0.5">Read-only live counts from active shipments &amp; school stops</p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5 text-[10px] font-black">
                <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-200"
                      x-text="'Available: ' + filteredDrivers.filter(d => d.workload_badge === 'Available').length"></span>
                <span class="px-2 py-0.5 rounded-full bg-blue-100 text-blue-800 border border-blue-200"
                      x-text="'Active: ' + filteredDrivers.filter(d => d.workload_badge === 'Active').length"></span>
                <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 border border-rose-200"
                      x-text="'Heavy Load: ' + filteredDrivers.filter(d => d.workload_badge === 'Heavy Load').length"></span>
                <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 border border-slate-200"
                      x-text="'On Backup / Rest: ' + filteredDrivers.filter(d => d.workload_badge === 'On Backup / Rest').length"></span>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider text-[10px] border-b border-slate-100">
                    <tr>
                        <th class="py-2.5 px-4">Driver &amp; Region</th>
                        <th class="py-2.5 px-4">Assigned Truck Plate</th>
                        <th class="py-2.5 px-4 text-right">Completed (Total / Today)</th>
                        <th class="py-2.5 px-4 text-right">Pending Stops</th>
                        <th class="py-2.5 px-4 text-center">Workload Badge</th>
                        <th class="py-2.5 px-4 text-right">Manifest</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-if="filteredDrivers.length === 0">
                        <tr>
                            <td colspan="6" class="py-6 px-4 text-center text-slate-400">No field drivers found for this region filter.</td>
                        </tr>
                    </template>
                    <template x-for="d in filteredDrivers" :key="'wl-' + d.id">
                        <tr class="hover:bg-blue-50/35 transition">
                            <td class="py-2.5 px-4">
                                <div class="font-bold text-slate-900" x-text="d.name"></div>
                                <span class="text-[10px] font-bold text-royal-700" x-text="d.assigned_region || 'All Regions'"></span>
                            </td>
                            <td class="py-2.5 px-4">
                                <span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200 font-mono font-semibold text-[11px] text-slate-700"
                                      x-text="d.truck_plate || 'Unassigned'"></span>
                            </td>
                            <td class="py-2.5 px-4 text-right font-mono">
                                <span class="font-black text-emerald-700" x-text="d.completed_total || 0"></span>
                                <span class="text-slate-400 mx-0.5">/</span>
                                <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 font-bold text-[10px]"
                                      x-text="(d.completed_today || 0) + ' today'"></span>
                            </td>
                            <td class="py-2.5 px-4 text-right font-mono font-black"
                                :class="(d.pending_stops || 0) >= 4 ? 'text-rose-700' : ((d.pending_stops || 0) > 0 ? 'text-amber-700' : 'text-emerald-700')"
                                x-text="d.pending_stops || 0"></td>
                            <td class="py-2.5 px-4 text-center">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-black border"
                                      :class="workloadBadgeClass(d.workload_badge)"
                                      x-text="d.workload_badge || 'Available'"></span>
                            </td>
                            <td class="py-2.5 px-4 text-right">
                                <a :href="'/drivers/' + d.id + '/shipments'"
                                   class="px-2.5 py-1 bg-slate-100 hover:bg-royal-600 hover:text-white text-slate-700 rounded font-bold text-[10px] transition">
                                    Shipments &rarr;
                                </a>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Drivers Cards Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">
        <template x-for="d in filteredDrivers" :key="d.id">
            <div class="bg-white rounded-xl shadow-xs border border-slate-200/80 overflow-hidden flex flex-col justify-between hover:shadow-md transition">
                <div class="p-5 bg-royal-sidebar text-white text-center">
                    <div class="w-14 h-14 mx-auto font-black text-lg text-white bg-blue-600 rounded-full flex items-center justify-center ring-2 ring-blue-300"
                         x-text="(d.name || 'D').charAt(0).toUpperCase()"></div>
                    <h4 class="mt-2 text-sm font-bold" x-text="d.name"></h4>
                    <p class="text-xs text-blue-200" x-text="(d.truck_plate || 'Unassigned Truck') + ' • ' + (d.years_exp || 5) + ' yrs exp.'"></p>
                    <div class="mt-2 flex flex-wrap items-center justify-center gap-1.5">
                        <span class="px-2 py-0.5 text-[10px] font-bold rounded border"
                              :class="d.status === 'On-Trip' ? 'text-emerald-300 bg-emerald-950/60 border-emerald-500/30' : 'text-sky-200 bg-blue-950/60 border-blue-400/30'"
                              x-text="'● ' + (d.status || 'Active')"></span>
                        <span class="px-2 py-0.5 text-[10px] font-bold text-amber-200 bg-amber-950/50 rounded border border-amber-400/30"
                              x-text="d.assigned_region || 'All Regions'"></span>
                        <span class="px-2 py-0.5 text-[10px] font-black rounded-full border"
                              :class="workloadBadgeClass(d.workload_badge)"
                              x-text="d.workload_badge || 'Available'"></span>
                    </div>
                </div>

                <div class="p-4 space-y-2 text-xs">
                    <div class="grid grid-cols-3 text-center pb-3 border-b border-slate-100">
                        <div>
                            <span class="font-black text-slate-800 block text-sm" x-text="d.assigned_schools_count || 0">0</span>
                            <span class="text-[10px] text-slate-400">Schools</span>
                        </div>
                        <div>
                            <span class="font-black text-emerald-600 block text-sm" x-text="Number(d.rating || 4.8).toFixed(1)">4.8</span>
                            <span class="text-[10px] text-slate-400">Rating</span>
                        </div>
                        <div>
                            <span class="font-black text-slate-800 block text-sm" x-text="d.total_trips || 0">0</span>
                            <span class="text-[10px] text-slate-400">Trips</span>
                        </div>
                    </div>
                    <div class="text-slate-600 space-y-1 pt-1 text-[11px]">
                        <p class="truncate"><i data-lucide="phone" class="w-3 h-3 inline mr-1.5 text-slate-400"></i><span class="font-mono" x-text="d.phone || '—'"></span></p>
                        <p class="truncate"><i data-lucide="mail" class="w-3 h-3 inline mr-1.5 text-slate-400"></i><span class="font-mono" x-text="d.email"></span></p>
                        <p class="truncate"><i data-lucide="credit-card" class="w-3 h-3 inline mr-1.5 text-slate-400"></i><span x-text="(d.license_no || 'N/A') + (d.license_expiry ? ' (Exp: ' + d.license_expiry + ')' : '')"></span></p>
                        <p class="truncate"><i data-lucide="map-pin" class="w-3 h-3 inline mr-1.5 text-slate-400"></i><span x-text="d.home_base || d.assigned_region || 'Cebu Hub'"></span></p>
                    </div>
                </div>

                <div class="p-3 bg-slate-50 border-t border-slate-100 flex gap-2">
                    <button @click="openProfile(d)" class="flex-1 py-1.5 bg-royal-600 hover:bg-royal-700 text-white rounded-lg text-xs font-bold transition">
                        View Profile
                    </button>
                    <a :href="'/drivers/' + d.id + '/shipments'"
                       class="flex-1 text-center py-1.5 bg-white border border-slate-300 hover:bg-royal-50 hover:border-royal-400 text-slate-800 rounded-lg text-xs font-bold transition">
                        Shipments
                    </a>
                </div>
            </div>
        </template>
    </div>

    <!-- MODAL: + ADD DRIVER -->
    <div x-show="addModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/55 backdrop-blur-xs">
        <div class="w-full max-w-lg bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-6 py-4 bg-royal-sidebar text-white flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i data-lucide="user-plus" class="w-5 h-5 text-emerald-300"></i>
                    <h3 class="text-sm font-bold">Add New Field Driver</h3>
                </div>
                <button @click="addModalOpen = false" class="text-blue-200 hover:text-white text-lg">&times;</button>
            </div>

            <form @submit.prevent="submitDriver()" class="p-6 space-y-4 text-xs">
                <div x-show="formError" x-cloak class="p-2.5 bg-rose-50 border border-rose-200 text-rose-700 rounded-lg font-semibold" x-text="formError"></div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Full Name *</label>
                        <input type="text" x-model="form.name" required placeholder="e.g. Danilo Santos"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Contact No. *</label>
                        <input type="text" x-model="form.phone" required placeholder="09XX-XXX-XXXX"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">License No. *</label>
                        <input type="text" x-model="form.license_no" required placeholder="e.g. N01-22-048192"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">License Expiry *</label>
                        <input type="date" x-model="form.license_expiry" required
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Assigned Region *</label>
                        <input type="text" list="driverDynamicRegionsList" x-model="form.assigned_region" required
                               placeholder="All Regions or type/select region..."
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg font-semibold">
                        <datalist id="driverDynamicRegionsList">
                            <option value="All Regions"></option>
                            <template x-for="reg in regions" :key="reg">
                                <option :value="reg"></option>
                            </template>
                        </datalist>
                        <p class="text-[10px] text-slate-400 mt-1"
                           x-text="regions.length > 0 ? ('Pick from ' + regions.length + ' detected region(s) or type a custom region.') : 'No regions loaded yet — type a custom region or upload this contract\'s Excel file.'"></p>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Assigned Vehicle</label>
                        <select x-model="form.assigned_vehicle_id" class="w-full px-3 py-2 border border-slate-300 rounded-lg font-semibold">
                            <option value="">Unassigned</option>
                            <template x-for="v in vehicles" :key="v.id">
                                <option :value="v.id" x-text="v.truck_code + ' • ' + v.plate_number + ' (' + v.vehicle_type + ')'"></option>
                            </template>
                        </select>
                    </div>
                </div>

                <div class="p-3 bg-blue-50/70 border border-blue-200 rounded-xl space-y-3">
                    <div class="text-[10px] font-black uppercase tracking-wider text-royal-800">Driver Mobile PWA Login Credentials (/driver/pwa)</div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Login Email *</label>
                            <input type="email" x-model="form.email" required placeholder="driver5@gke.ph"
                                   class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg font-mono">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Login Password *</label>
                            <input type="password" x-model="form.password" required minlength="6" placeholder="Min 6 characters"
                                   class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg">
                        </div>
                    </div>
                </div>

                <div class="pt-3 border-t flex justify-end gap-2">
                    <button type="button" @click="addModalOpen = false" class="px-4 py-2 bg-slate-100 rounded-lg font-bold text-slate-700">Cancel</button>
                    <button type="submit" :disabled="saving" class="px-5 py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-lg font-bold shadow-xs disabled:opacity-50">
                        <span x-text="saving ? 'Saving...' : 'Create Driver Account'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: VIEW DRIVER PROFILE -->
    <div x-show="profileModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
        <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-6 py-4 bg-royal-sidebar text-white flex items-center justify-between">
                <h3 class="text-sm font-bold">Field Driver Profile</h3>
                <button @click="profileModalOpen = false" class="text-blue-200 hover:text-white text-lg">&times;</button>
            </div>
            <div class="p-6 space-y-3 text-xs" x-show="selectedDriver">
                <div class="flex items-center gap-3 pb-3 border-b">
                    <div class="w-12 h-12 rounded-full bg-royal-700 text-white font-black text-lg flex items-center justify-center"
                         x-text="(selectedDriver?.name || 'D').charAt(0).toUpperCase()"></div>
                    <div>
                        <h4 class="text-sm font-black text-slate-900" x-text="selectedDriver?.name"></h4>
                        <p class="text-royal-700 font-semibold" x-text="selectedDriver?.assigned_region + ' • ' + (selectedDriver?.truck_plate || 'Unassigned')"></p>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div><span class="text-slate-400 font-bold block text-[10px] uppercase">Email</span><span class="font-mono font-semibold" x-text="selectedDriver?.email"></span></div>
                    <div><span class="text-slate-400 font-bold block text-[10px] uppercase">Phone</span><span class="font-mono font-semibold" x-text="selectedDriver?.phone || '—'"></span></div>
                    <div><span class="text-slate-400 font-bold block text-[10px] uppercase">License No.</span><span class="font-mono font-semibold" x-text="selectedDriver?.license_no || '—'"></span></div>
                    <div><span class="text-slate-400 font-bold block text-[10px] uppercase">License Expiry</span><span class="font-mono font-semibold" x-text="selectedDriver?.license_expiry || '—'"></span></div>
                </div>
                <div class="pt-4 border-t flex gap-2">
                    <a :href="'/drivers/' + selectedDriver?.id + '/shipments'" class="flex-1 text-center py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-xl font-bold">
                        Open Driver Shipments &amp; Assign Schools &rarr;
                    </a>
                </div>
            </div>
        </div>
    </div>

</div>

<script>
function driversPageApp() {
    return {
        drivers: [],
        vehicles: [],
        regions: [],
        regionFilter: '',
        addModalOpen: false,
        profileModalOpen: false,
        selectedDriver: null,
        saving: false,
        formError: '',
        toast: '',
        form: {
            name: '',
            license_no: '',
            license_expiry: '2028-06-30',
            phone: '',
            assigned_region: 'All Regions',
            assigned_vehicle_id: '',
            email: '',
            password: ''
        },

        get filteredDrivers() {
            if (!this.regionFilter) return this.drivers;
            return this.drivers.filter(d => d.assigned_region === this.regionFilter);
        },
        workloadBadgeClass(badge) {
            if (badge === 'Available') return 'bg-emerald-100 text-emerald-800 border-emerald-200';
            if (badge === 'Active') return 'bg-blue-100 text-blue-800 border-blue-200';
            if (badge === 'Heavy Load') return 'bg-rose-100 text-rose-800 border-rose-200';
            return 'bg-slate-100 text-slate-700 border-slate-200';
        },

        async init() {
            await Promise.all([this.loadRegions(), this.loadDrivers(), this.loadVehicles()]);
            this.$nextTick(() => lucide.createIcons());
        },
        async loadRegions() {
            const res = await fetch('/api/v1/regions');
            if (res.ok) {
                const data = await res.json();
                this.regions = data.regions || [];
            }
        },
        async loadDrivers() {
            const res = await fetch('/api/v1/drivers');
            if (res.ok) {
                const data = await res.json();
                this.drivers = data.drivers || [];
                this.$nextTick(() => lucide.createIcons());
            }
        },
        async loadVehicles() {
            const res = await fetch('/api/v1/vehicles');
            if (res.ok) {
                const data = await res.json();
                this.vehicles = data.vehicles || [];
            }
        },
        openAddModal() {
            this.form = {
                name: '',
                license_no: '',
                license_expiry: '2028-06-30',
                phone: '',
                assigned_region: this.regions[0] || 'All Regions',
                assigned_vehicle_id: '',
                email: '',
                password: ''
            };
            this.formError = '';
            this.addModalOpen = true;
            this.$nextTick(() => lucide.createIcons());
        },
        openProfile(d) {
            this.selectedDriver = d;
            this.profileModalOpen = true;
        },
        async submitDriver() {
            this.saving = true;
            this.formError = '';
            try {
                const res = await fetch('/api/v1/drivers', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(this.form)
                });
                const data = await res.json();
                if (!res.ok) {
                    this.formError = data.error || 'Failed to add driver.';
                    return;
                }
                this.addModalOpen = false;
                await Promise.all([this.loadDrivers(), this.loadVehicles()]);
                this.toast = `Field Driver ${this.form.name} (${this.form.email}) saved! They can now log in to /driver/pwa.`;
                setTimeout(() => this.toast = '', 5000);
            } finally {
                this.saving = false;
            }
        }
    };
}
</script>
@endsection
