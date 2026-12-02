@extends('layouts.admin')

@section('title', 'IAR Chain-of-Custody')
@section('page_title', 'Physical Inspection & Acceptance Report (IAR) Chain-of-Custody Tracker')

@section('content')
<div class="space-y-6" x-data="{
    handoffModal: false,
    selectedIar: null,
    newStatus: 'Received at Warehouse',
    newLocation: 'Cebu Central Warehouse Vault',
    condition: 'Complete Wet-Ink',
    remarks: '',
    openHandoff(iarNum, holder) {
        this.selectedIar = iarNum;
        this.handoffModal = true;
    },
    saveHandoff() {
        alert('Custody Transfer Confirmed! ' + this.selectedIar + ' updated to: ' + this.newStatus);
        this.handoffModal = false;
    }
}">

    <!-- Stage Progress Overview Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <!-- Stage 1 -->
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <span class="text-[10px] font-black uppercase tracking-wider text-blue-600 bg-blue-50 px-2 py-0.5 rounded">Stage 1</span>
                <i data-lucide="pen-tool" class="w-4 h-4 text-blue-600"></i>
            </div>
            <div class="text-2xl font-black text-slate-800 mt-2">14</div>
            <p class="text-xs font-bold text-slate-700">Signed at School</p>
            <p class="text-[11px] text-slate-400">Wet-ink by Principal</p>
        </div>

        <!-- Stage 2 -->
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <span class="text-[10px] font-black uppercase tracking-wider text-amber-600 bg-amber-50 px-2 py-0.5 rounded">Stage 2</span>
                <i data-lucide="truck" class="w-4 h-4 text-amber-600"></i>
            </div>
            <div class="text-2xl font-black text-slate-800 mt-2">8</div>
            <p class="text-xs font-bold text-slate-700">In-Transit Custody</p>
            <p class="text-[11px] text-slate-400">Driver Document Pouch</p>
        </div>

        <!-- Stage 3 -->
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <span class="text-[10px] font-black uppercase tracking-wider text-purple-600 bg-purple-50 px-2 py-0.5 rounded">Stage 3</span>
                <i data-lucide="archive" class="w-4 h-4 text-purple-600"></i>
            </div>
            <div class="text-2xl font-black text-slate-800 mt-2">19</div>
            <p class="text-xs font-bold text-slate-700">Received at Warehouse</p>
            <p class="text-[11px] text-slate-400">Cebu Vault Verified</p>
        </div>

        <!-- Stage 4 -->
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="flex items-center justify-between text-slate-400 mb-1">
                <span class="text-[10px] font-black uppercase tracking-wider text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded">Stage 4</span>
                <i data-lucide="check-check" class="w-4 h-4 text-emerald-600"></i>
            </div>
            <div class="text-2xl font-black text-emerald-700 mt-2">7</div>
            <p class="text-xs font-bold text-emerald-800">Submitted to DepEd</p>
            <p class="text-[11px] text-emerald-600">Cleared for Billing</p>
        </div>
    </div>

    <!-- Active Documents Custody List -->
    <div class="bg-white rounded-xl shadow-xs border border-slate-200/80 p-5">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-4 mb-4 border-b border-slate-100">
            <div>
                <h3 class="text-sm font-bold text-slate-800">Physical IAR Custody Manifest</h3>
                <p class="text-xs text-slate-500">Every physical wet-ink document must be logged at handoff to prevent loss and audit holdups.</p>
            </div>

            <div class="flex items-center gap-2">
                <div class="relative w-64">
                    <i data-lucide="barcode" class="absolute w-4 h-4 -translate-y-1/2 left-3 top-1/2 text-slate-400"></i>
                    <input type="text" placeholder="Scan Barcode / IAR #..."
                           class="w-full py-1.5 pl-9 pr-3 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500" />
                </div>
                <button class="px-3 py-1.5 bg-royal-600 hover:bg-royal-700 text-white rounded-lg text-xs font-bold transition shadow-xs flex items-center gap-1.5">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                    <span>Log Handoff</span>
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
                        <th class="py-3 px-3">Last Handoff</th>
                        <th class="py-3 px-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <!-- Doc 1: Naga NHS (In-Transit) -->
                    <tr class="hover:bg-slate-50/80 transition">
                        <td class="py-3.5 px-3 font-mono font-bold text-royal-700">IAR-2026-DEPED-0941</td>
                        <td class="py-3.5 px-3">
                            <span class="font-bold text-slate-800">Naga National High School</span>
                            <span class="block text-[11px] text-slate-500">ID: 119842 &bull; Region VII</span>
                        </td>
                        <td class="py-3.5 px-3 font-mono text-slate-600">BAR-DEPED-0941-NAGA</td>
                        <td class="py-3.5 px-3 font-semibold text-slate-800">Ramon Dela Cruz (Driver)</td>
                        <td class="py-3.5 px-3 text-slate-600">Driver Pouch &bull; TRK-001</td>
                        <td class="py-3.5 px-3">
                            <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-amber-100 text-amber-800">
                                ● In-Transit Custody
                            </span>
                        </td>
                        <td class="py-3.5 px-3 text-slate-500 font-medium">Nov 18, 14:55 PST</td>
                        <td class="py-3.5 px-3 text-right">
                            <button @click="openHandoff('IAR-2026-DEPED-0941', 'Ramon Dela Cruz')"
                                    class="px-2.5 py-1 bg-royal-600 hover:bg-royal-700 text-white rounded font-bold transition shadow-xs">
                                Transfer Custody
                            </button>
                        </td>
                    </tr>

                    <!-- Doc 2: Abellana NHS (Submitted to DepEd) -->
                    <tr class="hover:bg-slate-50/80 transition">
                        <td class="py-3.5 px-3 font-mono font-bold text-royal-700">IAR-2026-DEPED-0812</td>
                        <td class="py-3.5 px-3">
                            <span class="font-bold text-slate-800">Abellana National School</span>
                            <span class="block text-[11px] text-slate-500">ID: 303012 &bull; Region VII</span>
                        </td>
                        <td class="py-3.5 px-3 font-mono text-slate-600">BAR-DEPED-0812-ABELLANA</td>
                        <td class="py-3.5 px-3 font-semibold text-slate-800">DepEd Accounting Unit</td>
                        <td class="py-3.5 px-3 text-slate-600">DepEd Cebu City Division Office</td>
                        <td class="py-3.5 px-3">
                            <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-emerald-100 text-emerald-800">
                                ● Submitted to DepEd
                            </span>
                        </td>
                        <td class="py-3.5 px-3 text-slate-500 font-medium">Nov 17, 10:15 PST</td>
                        <td class="py-3.5 px-3 text-right">
                            <span class="px-2.5 py-1 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded font-bold">
                                Cleared
                            </span>
                        </td>
                    </tr>

                    <!-- Doc 3: Digos City NHS (Pending Handover) -->
                    <tr class="hover:bg-slate-50/80 transition">
                        <td class="py-3.5 px-3 font-mono font-bold text-amber-700">IAR-2026-DEPED-0750</td>
                        <td class="py-3.5 px-3">
                            <span class="font-bold text-slate-800">Digos City National High School</span>
                            <span class="block text-[11px] text-slate-500">ID: 302981 &bull; Region XI</span>
                        </td>
                        <td class="py-3.5 px-3 font-mono text-slate-600">BAR-DEPED-0750-DIGOS</td>
                        <td class="py-3.5 px-3 font-semibold text-slate-800">Mark Santos (Driver)</td>
                        <td class="py-3.5 px-3 text-slate-600">TRK-003 Driver Cabin</td>
                        <td class="py-3.5 px-3">
                            <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-blue-100 text-blue-800">
                                ● Signed at School
                            </span>
                        </td>
                        <td class="py-3.5 px-3 text-slate-500 font-medium">Nov 18, 11:20 PST</td>
                        <td class="py-3.5 px-3 text-right">
                            <button @click="openHandoff('IAR-2026-DEPED-0750', 'Mark Santos')"
                                    class="px-2.5 py-1 bg-royal-600 hover:bg-royal-700 text-white rounded font-bold transition shadow-xs">
                                Transfer Custody
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Custody Transfer Modal -->
    <div x-show="handoffModal" x-cloak class="relative z-50">
        <div x-show="handoffModal" x-transition.opacity class="fixed inset-0 bg-slate-900/40" @click="handoffModal = false"></div>
        <div class="fixed inset-0 flex items-center justify-center p-4">
            <div x-show="handoffModal" x-transition class="w-full max-w-md bg-white rounded-xl shadow-2xl p-6 border border-slate-200">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <div class="flex items-center gap-2 text-royal-700 font-bold text-sm">
                        <i data-lucide="arrow-right-left" class="w-5 h-5"></i>
                        <span>Transfer Physical IAR Custody</span>
                    </div>
                    <button @click="handoffModal = false" class="text-slate-400 hover:text-slate-600">
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>

                <div class="my-4 text-xs space-y-3">
                    <div class="p-3 bg-blue-50 border border-blue-200 rounded-lg">
                        <span class="text-slate-500 font-semibold">Document:</span>
                        <span class="font-mono font-bold text-royal-800 ml-1" x-text="selectedIar"></span>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-600 mb-1">New Custody Stage:</label>
                        <select x-model="newStatus" class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs font-semibold">
                            <option value="In-Transit">In-Transit (Driver Pouch / Transit)</option>
                            <option value="Received at Warehouse">Received at Warehouse (Hub Vault)</option>
                            <option value="Submitted to DepEd">Submitted to DepEd (Division Office)</option>
                        </select>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Receiving Physical Location:</label>
                        <input type="text" x-model="newLocation"
                               class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs" />
                    </div>

                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Document Physical Condition:</label>
                        <select x-model="condition" class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs">
                            <option value="Complete Wet-Ink">Complete Wet-Ink (Pristine, 3 copies)</option>
                            <option value="Minor Crease">Minor Crease / Intact</option>
                            <option value="Damaged">Damaged (Requires Re-Verification)</option>
                        </select>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Handoff Remarks / Security Bag Tag:</label>
                        <textarea x-model="remarks" placeholder="e.g. Scanned at Cebu Hub dock gate 2 by Warehouse Supervisor..." rows="2"
                                  class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs"></textarea>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button @click="handoffModal = false" class="px-3 py-1.5 bg-slate-100 text-slate-700 font-bold text-xs rounded-lg">Cancel</button>
                    <button @click="saveHandoff()" class="px-4 py-1.5 bg-royal-600 hover:bg-royal-700 text-white font-bold text-xs rounded-lg shadow-sm">Confirm Handoff</button>
                </div>
            </div>
        </div>
    </div>

</div>
@endsection
