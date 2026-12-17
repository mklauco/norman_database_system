{{-- navSection is shared by the section sub-menu header the page includes (backend/dashboard/header, backend/system-settings/header) --}}
@php
    $isDashboardSection = view()->shared('navSection') === 'dashboard';
    $isSystemSettingsSection = view()->shared('navSection') === 'system-settings';
@endphp
<nav x-data="{ open: false }" class="bg-white border-b border-gray-100">
    <!-- Primary Navigation Menu -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex">
                <!-- Logo -->
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('dashboard') }}">
                        {{-- <x-application-logo class="block h-9 w-auto fill-current text-gray-800" /> --}}
                        <img src="{{ asset('images/norman-logo.png') }}" alt="logo" class="block h-9 w-auto fill-current text-gray-800">
                    </a>
                </div>
                
                <!-- Navigation Links -->
                <div class="hidden space-x-8 lg:-my-px lg:ms-10 lg:flex">
                    @auth
                    <x-nav-link :href="route('dashboard')" :active="$isDashboardSection">
                        {{ __('Dashboard') }}
                    </x-nav-link>

                    @hasanyrole('super_admin|admin|user_manager')
                    <x-nav-link :href="route('backend.system-settings.index')" :active="$isSystemSettingsSection"
                        :class="$isSystemSettingsSection ? 'bg-purple-50 border-purple-500 text-gray-900' : 'hover:bg-purple-50'">
                        {{ __('System Settings') }}
                    </x-nav-link>
                    @endhasanyrole
                    @endauth
                    
                    <x-nav-link :href="route('home')" :active="(request()->routeIs('home') || request()->routeIs('databases.index') || request()->is('landing') || request()->is('sle/*') || request()->is('arbg/*') || request()->is('indoor/*') || request()->is('passive/*') || request()->is('prioritisation/*') || request()->is('bioassays/*') || request()->is('sars/*') || request()->is('empodat/*') || request()->is('susdat/*') || request()->is('ecotox/*') || request()->is('factsheets/*') || request()->is('microplastics') || request()->is('microplastics/*') || request()->is('bioactivity') || request()->is('bioactivity/*'))">
                        {{ __('Database Modules') }}
                    </x-nav-link>
                    
                    <x-nav-link :href="url('/').'/docs'" :active="request()->routeIs('apidoc')" target="_blank">
                        API Documentation 
                    </x-nav-link>
                    
                    
                    <!-- end individual navigation links -->
                </div>
            </div>
            
            @auth
            <!-- Settings Dropdown -->
            <div class="hidden lg:flex lg:items-center lg:ms-6 space-x-4">
                <!-- My Downloads Link -->
                <x-nav-link :href="route('export_downloads.index', ['user_id' => Auth::id()])" :active="request()->routeIs('export_downloads.index')">
                    {{ __('My downloads') }}
                </x-nav-link>
                
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-gray-500 bg-white hover:text-gray-700 focus:outline-hidden transition ease-in-out duration-150">
                            <div class="truncate max-w-48" title="{{ Auth::user()->full_name }}">{{ Auth::user()->full_name }}</div>
                            
                            <div class="ms-1">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </div>
                        </button>
                    </x-slot>
                    
                    <x-slot name="content">
                        <x-dropdown-link :href="route('profile.edit')">
                            {{ __('Profile') }}
                        </x-dropdown-link>
                        
                        <!-- Authentication -->
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            
                            <x-dropdown-link :href="route('logout')"
                            onclick="event.preventDefault();
                                                this.closest('form').submit();">
                            {{ __('Log Out') }}
                        </x-dropdown-link>
                    </form>
                </x-slot>
            </x-dropdown>
        </div>
        @endauth
        
        @guest
        <div class="hidden space-x-8 lg:-my-px lg:ms-10 lg:flex">
            <x-nav-link :href="route('register')" :active="request()->is('empodat/*')">
                Register
            </x-nav-link>
            <x-nav-link :href="route('login')" :active="request()->is('empodat/*')">
                Login
            </x-nav-link>
        </div>
        @endguest
        
        
        <!-- Hamburger -->
        <div class="-me-2 flex items-center lg:hidden">
            <button @click="open = ! open" class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-hidden focus:bg-gray-100 focus:text-gray-500 transition duration-150 ease-in-out">
                <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                    <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
    </div>
</div>

<!-- Responsive Navigation Menu -->
<div :class="{'block': open, 'hidden': ! open}" class="hidden lg:hidden">
    @auth
    <div class="pt-2 pb-3 space-y-1">
        <x-responsive-nav-link :href="route('dashboard')" :active="$isDashboardSection">
            {{ __('Dashboard') }}
        </x-responsive-nav-link>
        @hasanyrole('super_admin|admin|user_manager')
        <x-responsive-nav-link :href="route('backend.system-settings.index')" :active="$isSystemSettingsSection">
            {{ __('System Settings') }}
        </x-responsive-nav-link>
        @endhasanyrole
        <x-responsive-nav-link :href="route('export_downloads.index', ['user_id' => Auth::id()])" :active="request()->routeIs('export_downloads.index')">
            {{ __('My downloads') }}
        </x-responsive-nav-link>
    </div>
    
    <!-- Responsive Settings Options -->
    <div class="pt-4 pb-1 border-t border-gray-200">
        <div class="px-4">
            <div class="font-medium text-base text-gray-800 truncate" title="{{ Auth::user()->full_name }}">{{ Auth::user()->full_name }}</div>
        </div>
        
        <div class="mt-3 space-y-1">
            <x-responsive-nav-link :href="route('profile.edit')">
                {{ __('Profile') }}
            </x-responsive-nav-link>
            
            <!-- Authentication -->
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                
                <x-responsive-nav-link :href="route('logout')"
                onclick="event.preventDefault();
                                        this.closest('form').submit();">
                {{ __('Log Out') }}
            </x-responsive-nav-link>
        </form>
    </div>
</div>
    @endauth
    
    <!-- Add missing navigation links for mobile -->
    <div class="pt-2 pb-3 space-y-1">
        <x-responsive-nav-link :href="route('home')" :active="(request()->routeIs('databases.index') || request()->is('landing') || request()->is('sle/*') || request()->is('arbg/*') || request()->is('indoor/*') || request()->is('passive/*') || request()->is('prioritisation/*') || request()->is('bioassays/*') || request()->is('sars/*') || request()->is('empodat/*') || request()->is('susdat/*') || request()->is('ecotox/*') || request()->is('factsheets/*') || request()->is('microplastics') || request()->is('microplastics/*') || request()->is('bioactivity') || request()->is('bioactivity/*'))">
            {{ __('Database Modules') }}
        </x-responsive-nav-link>
        
        <x-responsive-nav-link :href="url('/').'/docs'" :active="request()->routeIs('apidoc')" target="_blank">
            API Documentation 
        </x-responsive-nav-link>
    </div>
    
    @guest
    <!-- Guest user navigation links for mobile -->
    <div class="pt-2 pb-3 space-y-1">
        <x-responsive-nav-link :href="route('register')" :active="request()->is('empodat/*')">
            Register
        </x-responsive-nav-link>
        <x-responsive-nav-link :href="route('login')" :active="request()->is('empodat/*')">
            Login
        </x-responsive-nav-link>
    </div>
    @endguest
</div>
</nav>
