@extends('layouts.admin')

@section('title', 'PDF Collage Reports — School Directory')
@section('page_title', 'PDF Collage Reports (2-Page DepEd Clearance Printer)')

@section('content')
<div class="space-y-5" x-data="pdfCollageListApp()" x-init="init()">

    <!-- Header Banner -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 p-5 bg-white rounded-xl shadow-xs border border-slate-200/80">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 text-[10px] font-black uppercase tracking-wider bg-royal-100 text-royal-800 rounded">2-Page Printable Layout</span>
                <span class="text-xs font-semibold text-slate-500">Page 1: 4 Watermarked Delivery Photos &bull; Page 2: 2–3 Signatory IDs</span>
            </div>
            <h3 class="text-base font-black text-slate-900 mt-1">Select a DepEd School to View &amp; Print 2-Page PDF Collage</h3>
            <p class="text-xs text-slate-500 mt-0.5">
                Showing <strong x-text="schools.length"></strong> of <strong x-text="total.toLocaleString()"></strong> schools. Search by 6-digit DepEd School ID or School Name, then click <strong>View &amp; Print 2-Page Collage</strong>.
            </p>
        </div>
        <div class="flex items-center gap-2 flex-shrink-0">
            <a href="/pod-audit" class="flex items-center gap-1.5 px-3.5 py-2 bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-200 rounded-lg text-xs font-bold transition">
                <i data-lucide="camera" class="w-4 h-4"></i>
                <span>Open POD Photo Audit</span>
            </a>
        </div>
    </div>

    <!-- Search & Filter Bar -->
    <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80 grid grid-cols-1 md:grid-cols-12 gap-3 text-xs">
        <div class="md:col-span-4 relative">
            <i data-lucide="search" class="absolute w-4 h-4 -translate-y-1/2 left-3 top-1/2 text-slate-400"></i>
            <input type="text" x-model="search" @keydown.enter="page = 1; loadSchools()"
                   placeholder="Search 6-digit School ID (e.g. 130774), School Name, Municipality..."
                   class="w-full py-2 pl-9 pr-3 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500" />
        </div>

        <div class="md:col-span-3">
            <select x-model="selectedRegion" :disabled="isRegionLocked" @change="selectedDivision = ''; page = 1; loadSchools()"
                    class="w-full py-2 px-2.5 bg-slate-50 border border-slate-200 rounded-lg font-semibold text-slate-700">
                <option value="All Regions">All Target GKE Regions (VI–XII, CARAGA)</option>
                <option value="NATIONWIDE">All Nationwide (9,734 Schools)</option>
                <option value="Region VI">Region VI</option>
                <option value="Region VII">Region VII</option>
                <option value="Region VIII">Region VIII</option>
                <option value="Region XI">Region XI</option>
                <option value="Region XII">Region XII</option>
                <option value="CARAGA Region">CARAGA Region</option>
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
                <option value="">All Statuses</option>
                <option value="HasPhotos">Has Uploaded Photos</option>
                <option value="Done">Done / Delivered</option>
                <option value="Pending">Pending</option>
                <option value="In-Transit">In-Transit</option>
            </select>
        </div>

        <div class="md:col-span-1">
            <button @click="page = 1; loadSchools()" class="w-full py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-lg font-bold transition">
                Filter
            </button>
        </div>
    </div>

    <!-- School-First Master List Table -->
    <div class="bg-white rounded-xl shadow-xs border border-slate-200/80 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider text-[10px] border-b border-slate-200">
                    <tr>
                        <th class="py-3 px-4">School ID &amp; Name</th>
                        <th class="py-3 px-4">Region / Division / Municipality</th>
                        <th class="py-3 px-4">Delivery Status</th>
                        <th class="py-3 px-4">Photo Count</th>
                        <th class="py-3 px-4">Remarks &amp; Authorization</th>
                        <th class="py-3 px-4 text-right">2-Page Collage Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-if="loading">
                        <tr>
                            <td colspan="6" class="py-10 text-center text-slate-400 font-semibold">Loading DepEd schools...</td>
                        </tr>
                    </template>
                    <template x-if="!loading && schools.length === 0">
                        <tr>
                            <td colspan="6" class="py-10 text-center text-slate-400 font-semibold">No schools match your search criteria.</td>
                        </tr>
                    </template>
                    <template x-for="s in schools" :key="s.id">
                        <tr class="hover:bg-blue-50/40 transition">
                            <td class="py-3 px-4">
                                <span class="px-1.5 py-0.5 bg-royal-100 text-royal-800 rounded font-mono font-bold text-[10px]" x-text="s.school_id"></span>
                                <div class="font-bold text-slate-900 mt-1" x-text="s.school_name"></div>
                                <div class="text-[10px] text-amber-800 font-semibold" x-text="(s.lot_no || 'LOT NO. 2, 9 & 11') + ' • ' + (s.total_cartons || 0) + ' ctns'"></div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-bold text-slate-800" x-text="s.region"></div>
                                <div class="text-slate-600" x-text="s.division"></div>
                                <div class="text-[10px] text-slate-400" x-text="s.municipality"></div>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold inline-flex items-center gap-1"
                                      :class="{
                                          'bg-emerald-100 text-emerald-800': isDone(s.delivery_status),
                                          'bg-blue-100 text-blue-800': s.delivery_status === 'In-Transit',
                                          'bg-rose-100 text-rose-800': s.delivery_status === 'Rejected',
                                          'bg-amber-100 text-amber-800': !isDone(s.delivery_status) && s.delivery_status !== 'In-Transit' && s.delivery_status !== 'Rejected'
                                      }">
                                    <span class="w-1.5 h-1.5 rounded-full"
                                          :class="{
                                              'bg-emerald-600': isDone(s.delivery_status),
                                              'bg-blue-600': s.delivery_status === 'In-Transit',
                                              'bg-rose-600': s.delivery_status === 'Rejected',
                                              'bg-amber-600': !isDone(s.delivery_status) && s.delivery_status !== 'In-Transit' && s.delivery_status !== 'Rejected'
                                          }"></span>
                                    <span x-text="isDone(s.delivery_status) ? 'Done' : (s.delivery_status || 'Pending')"></span>
                                </span>
                                <div x-show="s.date_received" class="text-[10px] font-mono text-slate-400 mt-1" x-text="s.date_received"></div>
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
                                <div x-show="s.rejected_photos_count > 0" class="text-[10px] font-bold text-rose-600 mt-0.5"
                                     x-text="s.rejected_photos_count + ' photo(s) rejected for re-take'"></div>
                            </td>
                            <td class="py-3 px-4 max-w-[240px]">
                                <div class="font-semibold text-slate-700 truncate" x-text="s.remarks || (isDone(s.delivery_status) ? 'Delivered' : 'Not yet delivered')"></div>
                                <div x-show="s.authorization" class="mt-1 inline-block px-1.5 py-0.5 rounded text-[10px] font-bold"
                                     :class="/need|lacking|waiting|no /i.test(s.authorization || '') ? 'bg-amber-100 text-amber-900' : 'bg-indigo-100 text-indigo-800'"
                                     x-text="s.authorization"></div>
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end gap-1.5">
                                    <a :href="'/pod-audit?school=' + encodeURIComponent(s.school_id)"
                                       class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg font-bold text-[11px] transition">
                                        Inspect POD
                                    </a>
                                    <a :href="'/reports/pdf-collage/' + encodeURIComponent(s.latest_delivery_id || s.school_id)" target="_blank"
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-royal-700 hover:bg-royal-800 text-white rounded-lg font-bold text-[11px] shadow-xs transition">
                                        <i data-lucide="printer" class="w-3.5 h-3.5"></i>
                                        <span>View &amp; Print 2-Page Collage</span>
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

<script>
function pdfCollageListApp() {
    return {
        authUser: window.__GKE_USER__ || null,
        schools: [],
        divisions: [],
        total: 0,
        page: 1,
        limit: 30,
        search: '',
        selectedRegion: 'All Regions',
        selectedDivision: '',
        selectedStatus: '',
        isRegionLocked: false,
        loading: false,

        isDone(st) {
            return ['done', 'delivered', 'completed'].includes(String(st || '').toLowerCase());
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
                    sort: 'photos_first'
                });
                const res = await fetch('/api/v1/schools?' + p.toString());
                if (res.ok) {
                    const data = await res.json();
                    this.schools = data.schools || [];
                    this.total = data.total || 0;
                    this.divisions = data.divisions || [];
                    this.$nextTick(() => lucide.createIcons());
                }
            } finally {
                this.loading = false;
            }
        }
    };
}
</script>
@endsection
