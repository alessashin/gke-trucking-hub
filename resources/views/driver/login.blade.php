<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-950">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Driver Sign In | GKE Field Delivery App</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        royal: {
                            50: '#eff6ff',
                            100: '#dbeafe',
                            500: '#3b82f6',
                            600: '#2563eb',
                            700: '#1d4ed8',
                            800: '#1e40af',
                            900: '#1e3a8a',
                            950: '#0e265c'
                        }
                    }
                }
            }
        }
    </script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.13.8/dist/cdn.min.js"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>[x-cloak] { display: none !important; }</style>
</head>
<body class="min-h-full font-sans antialiased flex items-center justify-center bg-gradient-to-b from-royal-950 via-slate-950 to-slate-900 p-0 sm:p-4"
      x-data="driverLoginApp()" x-init="$nextTick(() => lucide.createIcons())">

    <!-- Standalone Mobile App Shell -->
    <div class="w-full max-w-md min-h-screen sm:min-h-0 sm:rounded-3xl bg-white shadow-2xl overflow-hidden flex flex-col border border-slate-800/30">

        <!-- App Hero Header -->
        <div class="bg-gradient-to-br from-royal-950 via-royal-900 to-blue-700 text-white px-6 pt-10 pb-8 relative overflow-hidden">
            <div class="absolute -right-8 -top-8 w-36 h-36 rounded-full bg-blue-500/15"></div>
            <div class="absolute -left-10 -bottom-12 w-32 h-32 rounded-full bg-indigo-400/15"></div>

            <div class="relative z-10 flex items-center justify-between mb-6">
                <div class="flex items-center gap-2.5">
                    <div class="w-11 h-11 rounded-2xl bg-white/15 backdrop-blur-xs border border-white/25 flex items-center justify-center shadow-lg">
                        <i data-lucide="truck" class="w-6 h-6 text-white"></i>
                    </div>
                    <div>
                        <div class="text-sm font-black tracking-tight leading-none">GKE FIELD APP</div>
                        <div class="text-[10px] text-blue-200 font-semibold mt-0.5">DepEd SME Delivery PWA</div>
                    </div>
                </div>
                <span class="px-2.5 py-1 rounded-full bg-emerald-500/20 border border-emerald-400/40 text-emerald-200 text-[10px] font-bold flex items-center gap-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                    GPS Ready
                </span>
            </div>

            <div class="relative z-10">
                <h1 class="text-2xl font-black tracking-tight leading-tight">Field Driver Sign In</h1>
                <p class="text-xs text-blue-100/90 mt-1">
                    Enter your Driver ID / Email &amp; password to open your shift route, OSRM map, and POD photo camera.
                </p>
            </div>
        </div>

        <!-- Login Form Body -->
        <div class="flex-1 p-6 space-y-5 bg-white">
            <div x-show="error" x-cloak class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold flex items-start gap-2">
                <i data-lucide="alert-circle" class="w-4 h-4 flex-shrink-0 mt-0.5"></i>
                <span x-text="error"></span>
            </div>

            <form @submit.prevent="submitLogin()" class="space-y-4">
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">Driver ID or Email</label>
                    <div class="relative">
                        <i data-lucide="id-card" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                        <input type="text" x-model="identifier" required autocomplete="username"
                               placeholder="driver1@gke.ph or N01-14-089234"
                               class="w-full pl-10 pr-4 py-3 text-sm bg-slate-50 border border-slate-300 rounded-xl font-semibold text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-royal-600" />
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">Password</label>
                    <div class="relative">
                        <i data-lucide="lock" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                        <input :type="showPwd ? 'text' : 'password'" x-model="password" required autocomplete="current-password"
                               placeholder="Enter your driver password"
                               class="w-full pl-10 pr-12 py-3 text-sm bg-slate-50 border border-slate-300 rounded-xl font-semibold text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-royal-600" />
                        <button type="button" @click="showPwd = !showPwd"
                                class="absolute right-3 top-1/2 -translate-y-1/2 text-[11px] font-bold text-slate-500 hover:text-royal-700">
                            <span x-text="showPwd ? 'Hide' : 'Show'"></span>
                        </button>
                    </div>
                </div>

                <label class="flex items-center justify-between text-xs text-slate-600">
                    <span class="flex items-center gap-2 cursor-pointer font-semibold">
                        <input type="checkbox" x-model="remember" class="w-4 h-4 rounded text-royal-600" />
                        Keep me signed in on this phone (7 days)
                    </span>
                </label>

                <button type="submit" :disabled="submitting"
                        class="w-full py-3.5 bg-gradient-to-r from-royal-700 to-blue-600 hover:from-royal-800 hover:to-blue-700 text-white font-black text-sm rounded-xl shadow-lg flex items-center justify-center gap-2 transition disabled:opacity-60">
                    <i data-lucide="log-in" class="w-4 h-4"></i>
                    <span x-text="submitting ? 'Signing In...' : 'Sign In to Driver App'"></span>
                </button>
            </form>

            <!-- Quick Demo Driver Sign-In Buttons -->
            <div class="pt-4 border-t border-slate-200 space-y-2.5">
                <div class="flex items-center justify-between">
                    <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Quick Demo Driver Login</span>
                    <span class="text-[10px] font-mono text-slate-400">Pass: Driver@2026</span>
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <button type="button" @click="quickLogin('driver1@gke.ph', 'Driver@2026')"
                            class="p-2.5 rounded-xl border border-royal-200 bg-royal-50/70 hover:bg-royal-100 text-left transition">
                        <div class="text-xs font-black text-royal-900">Ramon Dela Cruz</div>
                        <div class="text-[10px] font-semibold text-royal-700">Region XII &bull; LAU 3764</div>
                    </button>
                    <button type="button" @click="quickLogin('driver2@gke.ph', 'Driver@2026')"
                            class="p-2.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-left transition">
                        <div class="text-xs font-black text-slate-800">Jose Reyes</div>
                        <div class="text-[10px] font-semibold text-slate-600">Region VII &bull; JAG 4512</div>
                    </button>
                    <button type="button" @click="quickLogin('driver3@gke.ph', 'Driver@2026')"
                            class="p-2.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-left transition">
                        <div class="text-xs font-black text-slate-800">Mark Santos</div>
                        <div class="text-[10px] font-semibold text-slate-600">Region XI &bull; DEF 9012</div>
                    </button>
                    <button type="button" @click="quickLogin('driver4@gke.ph', 'Driver@2026')"
                            class="p-2.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-left transition">
                        <div class="text-xs font-black text-slate-800">Pedro Garcia</div>
                        <div class="text-[10px] font-semibold text-slate-600">Region VI &bull; GHI 3456</div>
                    </button>
                </div>
            </div>

            <!-- Footer Link to Web Admin -->
            <div class="pt-3 text-center">
                <a href="/login" class="text-xs font-bold text-slate-500 hover:text-royal-700 transition">
                    Switch to Web Admin / Coordinator Portal &rarr;
                </a>
            </div>
        </div>
    </div>

    <script>
        function driverLoginApp() {
            return {
                identifier: '',
                password: '',
                remember: true,
                showPwd: false,
                submitting: false,
                error: '',

                async quickLogin(email, pwd) {
                    this.identifier = email;
                    this.password = pwd;
                    await this.submitLogin();
                },

                async submitLogin() {
                    this.error = '';
                    this.submitting = true;
                    try {
                        const res = await fetch('/api/v1/auth/login', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({
                                identifier: this.identifier.trim(),
                                email: this.identifier.trim(),
                                password: this.password,
                                remember: this.remember,
                                app_mode: 'driver'
                            })
                        });
                        const data = await res.json();
                        if (!res.ok) {
                            this.error = data.error || 'Unable to sign in. Check your Driver ID/Email and password.';
                            return;
                        }
                        window.location.href = '/driver/pwa';
                    } catch (err) {
                        this.error = 'Network error. Please check your connection and try again.';
                    } finally {
                        this.submitting = false;
                    }
                }
            };
        }
    </script>
</body>
</html>
