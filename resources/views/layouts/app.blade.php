<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>@yield('title', 'WIMS') · Valley View Township</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
@php($moduleNotificationCounts = app(\App\Services\ModuleNotificationCounts::class)->for(auth()->user()))
<div class="container-fluid">
    <div class="row">
        <aside id="appSidebar" class="side col-md-3 col-xl-2 p-3">
            <div class="mb-4">
                <img class="sidebar-logo" src="{{ asset('images/wims-logo.png') }}" alt="WIMS · Valley View Township" width="120" height="120">
            </div>
            <button type="button" id="sidebarToggle" class="sidebar-toggle" aria-controls="appSidebar" aria-expanded="true" title="Hide sidebar">
                <svg class="sidebar-toggle-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/><path d="M20 6v12"/></svg>
                <span class="sidebar-toggle-text">Hide sidebar</span>
            </button>
            <nav>
                @foreach(\App\Support\ModuleAccess::ROUTES as $module => $route)
                    @if(auth()->user()->canAccess($module))
                        @php($moduleLabel = $module==='job_order' && auth()->user()->hasRole('maintenance') ? 'Job Order Dashboard' : ($module==='reports' && auth()->user()->hasRole('inventory') ? 'Inventory Report' : ($module==='user_management' && auth()->user()->hasRole('president') ? 'Homeowners Management' : \App\Support\ModuleAccess::MODULES[$module])))
                        <a class="{{ request()->routeIs(str_replace('.index', '.*', $route)) || request()->routeIs($route) ? 'active' : '' }}" href="{{ route($route) }}" title="{{ $moduleLabel }}">
                            <x-module-icon :module="$module" />
                            <span class="sidebar-link-text">{{ $moduleLabel }}</span>
                            @if(($moduleNotificationCounts[$module] ?? 0) > 0)
                                <span class="module-notification-badge" aria-label="{{ $moduleNotificationCounts[$module] }} new notification{{ $moduleNotificationCounts[$module] === 1 ? '' : 's' }}">{{ $moduleNotificationCounts[$module] > 99 ? '99+' : $moduleNotificationCounts[$module] }}</span>
                            @endif
                        </a>
                    @endif
                @endforeach
                @if(auth()->user()->hasRole('admin', 'president') && auth()->user()->canAccess('monthly_fee'))
                    <a class="{{ request()->routeIs('monthly-fees.expenses-collected*') ? 'active' : '' }}" href="{{ route('monthly-fees.expenses-collected') }}" title="Expense">
                        <x-module-icon module="reports" />
                        <span class="sidebar-link-text">Expenses</span>
                    </a>
                @endif
                <a class="{{ request()->routeIs('password.change*') ? 'active' : '' }}" href="{{ route('password.change') }}" title="Change Password">
                    <svg class="module-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                    <span class="sidebar-link-text">Change Password</span>
                </a>
            </nav>
            <form method="post" action="{{ route('logout') }}" class="mt-4">
                @csrf
                <button class="btn btn-outline-light btn-sm w-100"><x-button-icon name="logout" /><span class="sidebar-signout-text">Sign out</span></button>
            </form>
        </aside>
        <main id="appMain" class="col-md-9 col-xl-10 p-4">
            <div class="d-flex justify-content-between mb-4">
                <div>
                    <h1 class="h3 mb-0">@yield('title')</h1>
                    <small class="text-muted">{{ auth()->user()->name }} · {{ ucfirst(auth()->user()->role) }}</small>
                </div>
                @if(request()->is('forms/*') && !request()->is('forms/requests*') && !request()->is('forms/templates*'))
                    <button type="button" class="btn btn-outline-success no-print align-self-start" onclick="window.print()"><x-button-icon name="view" />Print</button>
                @endif
            </div>
            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @yield('content')
        </main>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const sidebar = document.getElementById('appSidebar');
    const sidebarToggle = document.getElementById('sidebarToggle');
    const main = document.getElementById('appMain');
    const setSidebarCollapsed = collapsed => {
        sidebar.classList.toggle('is-collapsed', collapsed);
        main.classList.toggle('sidebar-main-expanded', collapsed);
        sidebarToggle.setAttribute('aria-expanded', String(!collapsed));
        sidebarToggle.title = collapsed ? 'Show sidebar' : 'Hide sidebar';
        sidebarToggle.querySelector('.sidebar-toggle-text').textContent = collapsed ? 'Show sidebar' : 'Hide sidebar';
        localStorage.setItem('wims-sidebar-collapsed', String(collapsed));
    };
    if (sidebar && sidebarToggle && main && window.innerWidth >= 768) {
        setSidebarCollapsed(localStorage.getItem('wims-sidebar-collapsed') === 'true');
        sidebarToggle.addEventListener('click', () => setSidebarCollapsed(!sidebar.classList.contains('is-collapsed')));
    }

    const makeFreeText = control => {
        control.type = 'text';
        control.placeholder = '';
        control.required = false;
    };

    document.querySelectorAll('form .visitor-section').forEach(section => {
        const heading = section.querySelector('h3');
        if (!heading) return;
        if (!heading.textContent.trim().startsWith('A.')) {
            section.querySelectorAll('input[type="date"], input[type="datetime-local"], input[type="time"]').forEach(control => {
                makeFreeText(control);
            });
            return;
        }

        const optionalLabel = label => /\boptional\b|if applicable|if allowed|if required|not specified/i.test(label.textContent);
        const choiceGroups = new Map();
        const markRequired = label => {
            if (!label || Array.from(label.children).some(child => child.classList.contains('form-required-field'))) return;
            const textNode = Array.from(label.childNodes).find(node => node.nodeType === Node.TEXT_NODE && node.textContent.trim());
            if (!textNode) {
                label.classList.add('form-required-field');
                return;
            }
            const text = document.createElement('span');
            text.className = 'form-required-field';
            text.textContent = textNode.textContent;
            label.replaceChild(text, textNode);
        };

        section.querySelectorAll('input, select, textarea').forEach(control => {
            if (control.disabled || control.type === 'hidden' || control.readOnly) return;
            const label = control.closest('label');
            if (label && optionalLabel(label)) return;

            if (control.type === 'checkbox' || control.type === 'radio') {
                if (!control.name) return;
                if (!choiceGroups.has(control.name)) choiceGroups.set(control.name, []);
                choiceGroups.get(control.name).push(control);
                return;
            }

            control.required = true;
            markRequired(label);
        });

        choiceGroups.forEach((controls, name) => {
            const groupLabel = controls[0].closest('.permit-nature')?.querySelector('.permit-nature-label') || controls[0].closest('label')?.parentElement;
            markRequired(groupLabel);
            const validateGroup = () => {
                const selected = controls.some(control => control.checked);
                controls[0].setCustomValidity(selected ? '' : 'Select at least one option.');
            };
            controls.forEach(control => control.addEventListener('change', validateGroup));
            controls[0].form?.addEventListener('submit', validateGroup);
        });
    });

    document.querySelectorAll('form .visitor-signatures input[type="date"], form .visitor-signatures input[type="datetime-local"], form .visitor-signatures input[type="time"], form .permit-signatures input[type="date"], form .permit-signatures input[type="datetime-local"], form .permit-signatures input[type="time"]').forEach(makeFreeText);
});
</script>
</body>
</html>
