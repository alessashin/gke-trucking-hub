@extends('layouts.admin')

@section('title', 'Vehicle Maintenance & Service Desk')
@section('page_title', 'Fleet Maintenance & Service Log')

@section('content')
<div class="space-y-6" x-data="maintenanceApp()" x-init="init()">

    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-5 bg-white rounded-xl shadow-xs border border-slate-200/80">
        <div>
            <div class="flex items-center gap-2">
                <a href="/vehicles" class="text-xs font-bold text-royal-600 hover:underline">&larr; Back to Fleet Vehicles</a>
                <span x-show="selectedVehicle" x-cloak class="px-2 py-0.5 bg-amber-100 text-amber-900 rounded text-[10px] font-black"
                      x-text="selectedVehicle ? ('Filtered: ' + selectedVehicle.truck_code + ' • ' + selectedVehicle.plate_number) : ''"></span>
            </div>
            <h3 class="text-base font-black text-slate-900 mt-1">Fleet Preventive Maintenance &amp; Repair Ledger</h3>
            <p class="text-xs text-slate-500">Schedule engine diagnostics, PMS oil changes, tire rotations, and track fleet service history.</p>
        </div>
        <div class="flex items-center gap-2">
            <select x-model="vehicleFilter" @change="loadLogs()" class="px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl font-bold text-slate-700">
                <option value="">All Vehicles</option>
                <template x-for="v in vehicles" :key="v.id">
                    <option :value="String(v.id)" x-text="v.truck_code + ' (' + v.plate_number + ')'"></option>
                </template>
            </select>
            <button @click="openLogModal()" class="flex items-center gap-1.5 px-4 py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-xl text-xs font-bold shadow-sm transition">
                <i data-lucide="plus-circle" class="w-4 h-4"></i>
                <span>+ Log Service</span>
            </button>
        </div>
    </div>

    <div x-show="toast" x-cloak class="p-3 bg-emerald-50 border border-emerald-300 text-emerald-900 rounded-xl text-xs font-bold flex items-center justify-between">
        <span x-text="toast"></span>
        <button @click="toast = ''">&times;</button>
    </div>

    <!-- Selected Vehicle Summary Strip (when ?vehicle=:id) -->
    <div x-show="selectedVehicle" x-cloak class="p-4 bg-gradient-to-r from-royal-950 to-royal-800 text-white rounded-xl shadow-md flex flex-wrap items-center justify-between gap-4 text-xs">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-white/15 flex items-center justify-center"><i data-lucide="truck" class="w-5 h-5 text-amber-300"></i></div>
            <div>
                <div class="font-black text-sm" x-text="selectedVehicle?.truck_code + ' • ' + selectedVehicle?.plate_number"></div>
                <div class="text-blue-200" x-text="selectedVehicle?.truck_model + ' (' + selectedVehicle?.vehicle_type + ') • Mileage: ' + Number(selectedVehicle?.current_mileage || 0).toLocaleString() + ' km'"></div>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <span class="px-2.5 py-1 rounded-lg bg-white/15 font-bold" x-text="'Status: ' + (selectedVehicle?.status || '')"></span>
            <a :href="'/tracking?vehicle=' + selectedVehicle?.id" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg font-bold">Track Truck &rarr;</a>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="text-xs font-semibold text-slate-500">Total Service Records</div>
            <div class="text-2xl font-black text-slate-900 mt-1" x-text="logs.length">0</div>
        </div>
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="text-xs font-semibold text-amber-600">Scheduled / In Progress</div>
            <div class="text-2xl font-black text-amber-700 mt-1" x-text="logs.filter(l => l.status !== 'Completed').length">0</div>
        </div>
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="text-xs font-semibold text-emerald-600">Completed Services</div>
            <div class="text-2xl font-black text-emerald-700 mt-1" x-text="logs.filter(l => l.status === 'Completed').length">0</div>
        </div>
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="text-xs font-semibold text-royal-600">Total Maintenance Cost</div>
            <div class="text-2xl font-black text-royal-900 mt-1" x-text="'₱' + totalCost.toLocaleString()">₱0</div>
        </div>
    </div>

    <!-- Service History Table -->
    <div class="bg-white rounded-xl shadow-xs border border-slate-200/80 overflow-hidden">
        <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
            <h4 class="text-xs font-black uppercase tracking-wider text-slate-700">Maintenance &amp; Service Records</h4>
            <span class="text-xs text-slate-500 font-semibold" x-text="logs.length + ' records'"></span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-500 uppercase text-[10px] border-b border-slate-200">
                    <tr>
                        <th class="py-3 px-4">Vehicle</th>
                        <th class="py-3 px-4">Service Type &amp; Notes</th>
                        <th class="py-3 px-4">Date &amp; Next Due</th>
                        <th class="py-3 px-4">Mileage</th>
                        <th class="py-3 px-4">Shop / Mechanic</th>
                        <th class="py-3 px-4 text-right">Cost (₱)</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-if="logs.length === 0">
                        <tr><td colspan="8" class="py-8 text-center text-slate-400">No service records found for this filter. Click "+ Log Service" to add one.</td></tr>
                    </template>
                    <template x-for="l in logs" :key="l.id">
                        <tr class="hover:bg-slate-50/80">
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 bg-royal-100 text-royal-800 rounded font-mono font-bold text-[10px]" x-text="l.truck_code || ('VEH-' + l.vehicle_id)"></span>
                                <div class="text-[11px] text-slate-500 mt-0.5" x-text="l.plate_number || ''"></div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-bold text-slate-900" x-text="l.service_type"></div>
                                <div class="text-[11px] text-slate-500 max-w-xs" x-text="l.notes || '—'"></div>
                            </td>
                            <td class="py-3 px-4 font-mono text-[11px]">
                                <div class="font-bold text-slate-800" x-text="l.service_date"></div>
                                <div class="text-slate-400" x-text="l.next_due_date ? ('Next: ' + l.next_due_date) : ''"></div>
                            </td>
                            <td class="py-3 px-4 font-mono text-slate-700" x-text="Number(l.mileage_at_service || 0).toLocaleString() + ' km'"></td>
                            <td class="py-3 px-4 text-slate-700" x-text="l.mechanic_shop || 'GKE Fleet Bay'"></td>
                            <td class="py-3 px-4 text-right font-mono font-bold text-slate-900" x-text="'₱' + Number(l.cost_php || 0).toLocaleString()"></td>
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                      :class="{
                                          'bg-emerald-100 text-emerald-800': l.status === 'Completed',
                                          'bg-blue-100 text-blue-800': l.status === 'In Progress',
                                          'bg-amber-100 text-amber-800': l.status === 'Scheduled'
                                      }"
                                      x-text="l.status"></span>
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <button type="button" @click="openEditModal(l)"
                                            class="px-2.5 py-1 bg-royal-50 hover:bg-royal-100 text-royal-800 border border-royal-200 rounded font-bold text-[10px] transition">
                                        Edit
                                    </button>
                                    <button x-show="l.status !== 'Completed'" type="button" @click="markCompleted(l)"
                                            class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded font-bold text-[10px] transition">
                                        Mark Completed
                                    </button>
                                    <span x-show="l.status === 'Completed'" class="text-[10px] text-emerald-600 font-bold px-1">✓ Done</span>
                                    <button type="button" @click="deleteLog(l)" title="Delete service record"
                                            class="px-2 py-1 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded font-bold text-[10px] transition">
                                        Del
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    <!-- MODAL: + LOG / EDIT SERVICE -->
    <div x-show="logModalOpen" x-cloak @keydown.escape.window="if (logModalOpen) closeLogModal()"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/55 backdrop-blur-xs">
        <div @click.away="closeLogModal()" class="w-full max-w-lg bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-6 py-4 bg-royal-sidebar text-white flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i data-lucide="wrench" class="w-5 h-5 text-amber-300"></i>
                    <h3 class="text-sm font-bold" x-text="editingLogId ? ('Edit Maintenance Record #' + editingLogId) : 'Log Vehicle Maintenance / Service'"></h3>
                </div>
                <button type="button" @click="closeLogModal()" class="text-blue-200 hover:text-white text-lg">&times;</button>
            </div>
            <form @submit.prevent="submitLog()" class="p-6 space-y-4 text-xs">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Vehicle *</label>
                        <select x-model="form.vehicle_id" required @change="syncVehicleMileage()"
                                class="w-full px-3 py-2 border border-slate-300 rounded-lg font-semibold">
                            <option value="">Select Truck...</option>
                            <template x-for="v in vehicles" :key="v.id">
                                <option :value="String(v.id)" x-text="v.truck_code + ' • ' + v.plate_number"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Status *</label>
                        <select x-model="form.status" class="w-full px-3 py-2 border border-slate-300 rounded-lg font-semibold">
                            <option value="Scheduled">Scheduled</option>
                            <option value="In Progress">In Progress</option>
                            <option value="Completed">Completed</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-600 mb-1">Service Type *</label>
                    <input type="text" x-model="form.service_type" required placeholder="e.g. Preventive Maintenance (PMS), Brake Overhaul, Tire Replacement"
                           class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                </div>

                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Service Date *</label>
                        <input type="date" x-model="form.service_date" required class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Mileage (km)</label>
                        <input type="number" x-model.number="form.mileage_at_service" min="0" class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Cost (₱)</label>
                        <input type="number" x-model.number="form.cost_php" min="0" step="100" class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Mechanic / Service Shop</label>
                        <input type="text" x-model="form.mechanic_shop" placeholder="e.g. Isuzu Cebu Fleet Service"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Next Due Date</label>
                        <input type="date" x-model="form.next_due_date" class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono">
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-600 mb-1">Service Notes / Parts Replaced</label>
                    <textarea x-model="form.notes" rows="2" placeholder="Describe work performed or issues detected..."
                              class="w-full px-3 py-2 border border-slate-300 rounded-lg"></textarea>
                </div>

                <div class="pt-3 border-t flex justify-end gap-2">
                    <button type="button" @click="closeLogModal()" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 rounded-lg font-bold text-slate-700 transition">Cancel</button>
                    <button type="submit" :disabled="saving" class="px-5 py-2 bg-royal-600 hover:bg-royal-700 disabled:opacity-50 text-white rounded-lg font-bold shadow-xs transition">
                        <span x-text="saving ? 'Saving...' : (editingLogId ? 'Update Service Log' : 'Save Service Log')"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>

<script>
function maintenanceApp() {
    return {
        vehicles: [],
        logs: [],
        vehicleFilter: '',
        logModalOpen: false,
        editingLogId: null,
        saving: false,
        toast: '',
        form: {
            vehicle_id: '',
            service_type: '',
            service_date: new Date().toISOString().slice(0, 10),
            mileage_at_service: 0,
            cost_php: 5000,
            mechanic_shop: 'GKE Central Fleet Workshop',
            status: 'Scheduled',
            next_due_date: '',
            notes: ''
        },

        get selectedVehicle() {
            if (!this.vehicleFilter) return null;
            return this.vehicles.find(v => String(v.id) === String(this.vehicleFilter) || v.truck_code === this.vehicleFilter) || null;
        },
        get totalCost() {
            return this.logs.reduce((s, l) => s + Number(l.cost_php || 0), 0);
        },

        async init() {
            const urlP = new URLSearchParams(window.location.search);
            const vParam = urlP.get('vehicle');
            const vRes = await fetch('/api/v1/vehicles');
            if (vRes.ok) {
                const vData = await vRes.json();
                this.vehicles = vData.vehicles || [];
                if (vParam) {
                    const match = this.vehicles.find(v => String(v.id) === vParam || v.truck_code.toLowerCase() === vParam.toLowerCase());
                    if (match) this.vehicleFilter = String(match.id);
                }
            }
            await this.loadLogs();
            this.$nextTick(() => lucide.createIcons());
        },
        async loadLogs() {
            const q = this.vehicleFilter ? '?vehicle=' + encodeURIComponent(this.vehicleFilter) : '';
            const res = await fetch('/api/v1/maintenance' + q);
            if (res.ok) {
                const data = await res.json();
                this.logs = data.logs || [];
            }
        },
        openLogModal() {
            this.editingLogId = null;
            const preVeh = this.selectedVehicle || this.vehicles[0];
            this.form = {
                vehicle_id: preVeh ? String(preVeh.id) : '',
                service_type: '',
                service_date: new Date().toISOString().slice(0, 10),
                mileage_at_service: preVeh ? Number(preVeh.current_mileage || 0) : 0,
                cost_php: 6500,
                mechanic_shop: 'GKE Central Fleet Workshop',
                status: 'Scheduled',
                next_due_date: '',
                notes: ''
            };
            this.logModalOpen = true;
            this.$nextTick(() => lucide.createIcons());
        },
        openEditModal(log) {
            this.editingLogId = Number(log.id);
            this.form = {
                vehicle_id: String(log.vehicle_id || ''),
                service_type: log.service_type || '',
                service_date: (log.service_date || '').slice(0, 10) || new Date().toISOString().slice(0, 10),
                mileage_at_service: Number(log.mileage_at_service || 0),
                cost_php: Number(log.cost_php || 0),
                mechanic_shop: log.mechanic_shop || 'GKE Central Fleet Workshop',
                status: log.status || 'Scheduled',
                next_due_date: (log.next_due_date || '').slice(0, 10),
                notes: log.notes || ''
            };
            this.logModalOpen = true;
            this.$nextTick(() => lucide.createIcons());
        },
        closeLogModal() {
            this.logModalOpen = false;
            this.editingLogId = null;
        },
        syncVehicleMileage() {
            if (this.editingLogId) return;
            const v = this.vehicles.find(x => String(x.id) === String(this.form.vehicle_id));
            if (v) this.form.mileage_at_service = Number(v.current_mileage || 0);
        },
        async submitLog() {
            this.saving = true;
            try {
                const isEdit = Boolean(this.editingLogId);
                const url = isEdit ? `/api/v1/maintenance/${this.editingLogId}` : '/api/v1/maintenance';
                const res = await fetch(url, {
                    method: isEdit ? 'PUT' : 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(this.form)
                });
                const data = await res.json();
                if (!res.ok) { window.gkeNotify?.(data.error || 'Failed to save service log', 'error'); return; }
                this.closeLogModal();
                await this.loadLogs();
                this.toast = isEdit
                    ? `Updated service record #${data.log?.id || ''} (${data.log?.truck_code || 'vehicle'})!`
                    : `Service log saved for ${data.log?.truck_code || 'vehicle'}!`;
                setTimeout(() => this.toast = '', 4500);
            } finally {
                this.saving = false;
            }
        },
        async deleteLog(log) {
            if (!confirm(`Delete maintenance record "${log.service_type}" (${log.truck_code || 'VEH-' + log.vehicle_id})?`)) return;
            const res = await fetch(`/api/v1/maintenance/${log.id}`, { method: 'DELETE' });
            const data = await res.json();
            if (!res.ok) { window.gkeNotify?.(data.error || 'Failed to delete service log', 'error'); return; }
            await this.loadLogs();
            this.toast = `Deleted service record "${log.service_type}".`;
            setTimeout(() => this.toast = '', 4000);
        },
        async markCompleted(log) {
            const res = await fetch(`/api/v1/maintenance/${log.id}`, {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ status: 'Completed' })
            });
            if (res.ok) {
                await this.loadLogs();
                this.toast = `Marked "${log.service_type}" as Completed and updated vehicle status to Active.`;
                setTimeout(() => this.toast = '', 4000);
            }
        }
    };
}
</script>
@endsection
