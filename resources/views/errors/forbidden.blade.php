@extends('layouts.admin')

@section('title', 'Access Restricted')
@section('page_title', 'Access Restricted')

@section('content')
<div class="max-w-xl mx-auto mt-10 bg-white rounded-2xl border border-slate-200 shadow-lg overflow-hidden">
    <div class="px-6 py-4 bg-gradient-to-r from-royal-950 via-royal-900 to-rose-800 text-white flex items-center justify-between">
        <div class="flex items-center gap-2.5">
            <div class="w-9 h-9 rounded-xl bg-white/15 border border-white/25 flex items-center justify-center">
                <i data-lucide="shield-alert" class="w-5 h-5 text-amber-300"></i>
            </div>
            <div>
                <h1 class="text-sm font-black tracking-tight">403 — Feature Access Restricted</h1>
                <p class="text-[11px] text-blue-100/90">Role-based permission check</p>
            </div>
        </div>
        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-white/15 border border-white/25">403</span>
    </div>

    <div class="p-6 space-y-4 text-xs text-slate-600">
        <p class="text-sm font-bold text-slate-900">
            Your account does not have permission to access <span class="text-rose-700">{{ $deniedFeature ?? 'this module' }}</span>.
        </p>
        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
            <div><span class="font-bold text-slate-700">Assigned Role Title:</span> <span class="font-semibold text-royal-800">{{ $userDisplayRole ?? 'Staff' }}</span></div>
            <div><span class="font-bold text-slate-700">Required Permission:</span> <code class="px-1.5 py-0.5 rounded bg-rose-50 text-rose-800 font-mono font-bold">{{ $requiredPermission ?? 'restricted' }}</code></div>
        </div>
        <p class="text-slate-500">
            Contact your Super Admin if you need this feature enabled for your account. Use the sidebar or the button below to open a module assigned to you.
        </p>

        <div class="pt-2 flex flex-wrap items-center gap-2">
            <a href="{{ $fallbackPath ?? '/login' }}"
               class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-royal-600 hover:bg-royal-700 text-white font-bold shadow-xs transition">
                <i data-lucide="arrow-right-circle" class="w-4 h-4"></i>
                <span>{{ $fallbackLabel ?? 'Open Allowed Workspace' }}</span>
            </a>
        </div>
    </div>
</div>
@endsection
