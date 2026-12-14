<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="theme-color" content="#0e265c">
    <link rel="icon" type="image/png" href="/images/cleangkelogo.png">
    <link rel="apple-touch-icon" href="/images/cleangkelogo.png">
    <link rel="manifest" href="/manifest.webmanifest">
    <title>Sign In | Driver Portal</title>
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
<body class="min-h-full font-sans antialiased flex items-center justify-center bg-gradient-to-br from-royal-950 via-royal-900 to-blue-800 p-4 sm:p-6"
      x-data="driverLoginApp()" x-init="$nextTick(() => lucide.createIcons())">

    <div class="w-full max-w-md bg-white rounded-3xl shadow-2xl border border-white/20 overflow-hidden">
        <!-- Welcoming Header -->
        <div class="px-8 pt-9 pb-6 text-center bg-gradient-to-b from-royal-50/80 to-white border-b border-slate-100">
            <div class="w-20 h-20 mx-auto rounded-full bg-white border-4 border-royal-100 shadow-md flex items-center justify-center overflow-hidden">
                <img src="/images/cleangkelogo.png" alt="GKE Driver Portal Logo"
                     class="w-full h-full object-cover rounded-full"
                     onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                <span class="hidden w-full h-full rounded-full bg-gradient-to-br from-royal-700 to-blue-600 text-white font-black text-lg items-center justify-center">GKE</span>
            </div>
            <h1 class="mt-4 text-2xl font-black tracking-tight text-slate-900">Driver Portal</h1>
            <p class="mt-1 text-xs font-medium text-slate-500">
                Cebu City HQ &bull; Brgy. Tiguman, Digos City Hub
            </p>
        </div>

        <!-- Login Form Body -->
        <div class="p-7 sm:p-8">
            <div x-show="error" x-cloak class="mb-5 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold flex items-start gap-2">
                <i data-lucide="alert-circle" class="w-4 h-4 flex-shrink-0 mt-0.5"></i>
                <span x-text="error"></span>
            </div>

            <form @submit.prevent="submitLogin()" class="space-y-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Email / Username</label>
                    <div class="relative">
                        <i data-lucide="user" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                        <input type="text" x-model="identifier" required autocomplete="username"
                               placeholder="Enter your email or username"
                               class="w-full pl-10 pr-4 py-3 text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-royal-600 transition" />
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Password</label>
                    <div class="relative">
                        <i data-lucide="lock" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                        <input :type="showPwd ? 'text' : 'password'" x-model="password" required autocomplete="current-password"
                               placeholder="Enter your password"
                               class="w-full pl-10 pr-12 py-3 text-sm bg-slate-50 border border-slate-300 rounded-xl text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-royal-600 transition" />
                        <button type="button" @click="showPwd = !showPwd"
                                class="absolute right-3 top-1/2 -translate-y-1/2 text-xs font-semibold text-slate-500 hover:text-royal-700">
                            <span x-text="showPwd ? 'Hide' : 'Show'"></span>
                        </button>
                    </div>
                </div>

                <label class="flex items-center gap-2 cursor-pointer text-xs text-slate-600 font-medium pt-0.5">
                    <input type="checkbox" x-model="remember" class="w-4 h-4 rounded text-royal-600 border-slate-300" />
                    <span>Keep me signed in on this phone</span>
                </label>

                <button type="submit" :disabled="submitting"
                        class="w-full py-3.5 bg-gradient-to-r from-royal-800 via-royal-700 to-blue-600 hover:from-royal-900 hover:to-blue-700 text-white font-bold text-sm rounded-xl shadow-lg shadow-blue-900/20 flex items-center justify-center gap-2 transition disabled:opacity-60">
                    <i x-show="!submitting" data-lucide="log-in" class="w-4 h-4"></i>
                    <span x-text="submitting ? 'Signing In...' : 'Sign In'"></span>
                </button>
            </form>

            <div class="mt-6 pt-5 border-t border-slate-100 text-center">
                <a href="/login" class="text-xs font-semibold text-royal-700 hover:text-royal-900 hover:underline">
                    Staff or Coordinator? Sign in to GKE Logistics Hub &rarr;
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
                            this.error = data.error || 'Unable to sign in. Please check your email/username and password.';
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
        document.addEventListener('DOMContentLoaded', () => lucide.createIcons());
    </script>
</body>
</html>
