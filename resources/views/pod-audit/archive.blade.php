@extends('layouts.admin')

@section('title', 'Photo Archive & ZIP Export')
@section('page_title', 'POD Photo Archive & Bulk ZIP Export')

@section('content')
<div class="space-y-5" x-data="photoArchiveApp()" x-init="init()">

    <!-- Header Toolbar -->
    <div class="p-5 bg-white rounded-2xl border border-slate-200/80 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full bg-royal-50 text-royal-800 border border-royal-200 text-[10px] font-black uppercase"
                      x-text="(activeProject?.code || 'SME2') + ' Photo Archive'"></span>
                <span class="text-xs text-slate-500 font-semibold"
                      x-text="folders.length + ' School Folder(s) • ' + totalPhotos + ' Archived Photo(s)'"></span>
            </div>
            <h2 class="text-lg font-black text-slate-900 mt-1">DepEd School POD Photo Folders &amp; Tamper-Evident ZIP Export</h2>
            <p class="text-xs text-slate-500 mt-0.5">
                Browse archived delivery and signatory ID folders by region and school, or export ZIP bundles with a SHA-256 audit manifest.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="/admin/pod-audit"
               class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition">
                &larr; POD Photo Audit
            </a>
            <a :href="'/api/v1/photo-archive/export.zip' + (selectedRegion && selectedRegion !== 'All Regions' ? '?region=' + encodeURIComponent(selectedRegion) : '')"
               class="px-4 py-2 bg-royal-700 hover:bg-royal-800 text-white rounded-xl text-xs font-bold shadow-sm flex items-center gap-1.5 transition">
                <i data-lucide="archive" class="w-4 h-4"></i>
                <span x-text="selectedRegion && selectedRegion !== 'All Regions' ? ('Export ' + selectedRegion + ' ZIP') : 'Export All Archived ZIP'"></span>
            </a>
        </div>
    </div>

    <!-- Search & Region Filter -->
    <div class="p-4 bg-white rounded-xl border border-slate-200/80 shadow-xs flex flex-col sm:flex-row items-stretch sm:items-center gap-3 text-xs">
        <div class="relative flex-1">
            <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
            <input type="text" x-model="searchQuery" @input.debounce.250ms="loadArchive()"
                   placeholder="Filter folders by School ID, School Name, or Region..."
                   class="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500" />
        </div>
        <select x-model="selectedRegion" @change="loadArchive()"
                class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg font-semibold text-slate-700">
            <option value="All Regions">All Regions</option>
            <template x-for="reg in regions" :key="reg">
                <option :value="reg" x-text="reg"></option>
            </template>
        </select>
    </div>

    <!-- Empty State -->
    <div x-show="!loading && folders.length === 0" x-cloak
         class="p-10 bg-white rounded-2xl border border-dashed border-slate-300 text-center space-y-2">
        <div class="text-sm font-black text-slate-700">No archived POD photo folders found</div>
        <p class="text-xs text-slate-500">Captured and synced school delivery photos will appear here grouped into downloadable folders.</p>
    </div>

    <!-- School Photo Folders Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <template x-for="f in folders" :key="f.school_id">
            <div class="bg-white rounded-2xl border border-slate-200/90 shadow-xs overflow-hidden flex flex-col">
                <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="px-2 py-0.5 rounded bg-royal-100 text-royal-800 font-mono font-bold text-[10px]" x-text="f.school_id"></span>
                            <span class="px-2 py-0.5 rounded bg-slate-200 text-slate-700 font-bold text-[10px]" x-text="f.region"></span>
                            <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold text-[10px]" x-text="f.photos.length + ' photos'"></span>
                            <span x-show="f.delivered_at" class="px-2 py-0.5 rounded bg-white border border-slate-200 text-slate-600 font-semibold text-[10px]"
                                  x-text="'Delivered: ' + formatDateTimeDisplay(f.delivered_at)"></span>
                        </div>
                        <h3 class="text-sm font-black text-slate-900 mt-1 truncate" x-text="f.school_name"></h3>
                        <p class="text-[11px] text-slate-500 truncate" x-text="[f.municipality, f.division].filter(Boolean).join(', ')"></p>
                    </div>
                    <div class="flex items-center gap-1.5 flex-shrink-0">
                        <a :href="'/admin/pod-audit?school=' + encodeURIComponent(f.school_id)"
                           class="px-2.5 py-1.5 bg-white hover:bg-slate-100 border border-slate-300 text-slate-700 rounded-lg text-[11px] font-bold">
                            Audit
                        </a>
                        <a :href="'/api/v1/photo-archive/export.zip?school_id=' + encodeURIComponent(f.school_id)"
                           class="px-2.5 py-1.5 bg-royal-700 hover:bg-royal-800 text-white rounded-lg text-[11px] font-bold flex items-center gap-1">
                            <i data-lucide="download" class="w-3.5 h-3.5"></i>
                            <span>ZIP</span>
                        </a>
                    </div>
                </div>

                <div class="p-4 grid grid-cols-4 sm:grid-cols-7 gap-2">
                    <template x-for="p in f.photos" :key="p.id">
                        <div class="rounded-lg border border-slate-200 overflow-hidden bg-slate-50 text-center">
                            <div class="aspect-square bg-slate-900 overflow-hidden">
                                <img :src="p.watermarked_path" :alt="p.slot_code" loading="lazy" class="w-full h-full object-cover" />
                            </div>
                            <div class="py-1 px-1 text-[9px] font-black text-slate-700 truncate" x-text="p.slot_code"></div>
                        </div>
                    </template>
                </div>
            </div>
        </template>
    </div>

</div>

<script>
function photoArchiveApp() {
    return {
        activeProject: window.__GKE_PROJECT__ || null,
        folders: [],
        regions: [],
        totalPhotos: 0,
        searchQuery: '',
        selectedRegion: 'All Regions',
        loading: true,
        formatDateTimeDisplay(val) {
            if (!val) return '';
            const d = new Date(String(val).trim());
            if (Number.isNaN(d.getTime())) return String(val);
            return d.toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' });
        },
        async init() {
            await this.loadArchive();
        },
        async loadArchive() {
            this.loading = true;
            try {
                const p = new URLSearchParams();
                if (this.searchQuery.trim()) p.set('q', this.searchQuery.trim());
                if (this.selectedRegion && this.selectedRegion !== 'All Regions') p.set('region', this.selectedRegion);
                const res = await fetch('/api/v1/photo-archive?' + p.toString(), { cache: 'no-store' });
                if (res.ok) {
                    const data = await res.json();
                    this.folders = data.folders || [];
                    this.regions = data.regions || [];
                    this.totalPhotos = Number(data.total_photos || 0);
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
