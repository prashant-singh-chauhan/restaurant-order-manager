@php($user = auth()->user())

<li class="menu-title">{{ $user->name }}</li>

<li>
    <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard*')])>
        Dashboard
    </a>
</li>

@role('owner')
    <li><a href="{{ route('menu') }}" @class(['active' => request()->routeIs('menu')])>Menu</a></li>
    <li><a href="{{ route('tables') }}" @class(['active' => request()->routeIs('tables')])>Tables</a></li>
    <li><a href="{{ route('coupons') }}" @class(['active' => request()->routeIs('coupons')])>Coupons</a></li>
    <li><a href="{{ route('reports.z') }}" @class(['active' => request()->routeIs('reports.z')])>Z-Report</a></li>
@endrole

@hasanyrole('owner|super-admin')
    <li><a class="pointer-events-none opacity-50">Outlets <span class="badge badge-ghost badge-sm">Phase 1+</span></a></li>
    <li><a class="pointer-events-none opacity-50">Staff <span class="badge badge-ghost badge-sm">Phase 1+</span></a></li>
@endhasanyrole

@role('receptionist')
    <li>
        <a href="{{ route('dashboard.reception') }}" @class(['active' => request()->routeIs('dashboard.reception')])>
            Reception board
        </a>
    </li>
@endrole

@role('kitchen')
    <li>
        <a href="{{ route('dashboard.kitchen') }}" @class(['active' => request()->routeIs('dashboard.kitchen')])>
            Kitchen display
        </a>
    </li>
@endrole

@role('waiter')
    <li>
        <a href="{{ route('dashboard.waiter') }}" @class(['active' => request()->routeIs('dashboard.waiter')])>
            My floor
        </a>
    </li>
@endrole

@role('super-admin')
    <li><a class="pointer-events-none opacity-50">Tenants <span class="badge badge-ghost badge-sm">Phase 9</span></a></li>
@endrole

<li class="mt-6">
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="w-full text-left text-error">Sign out</button>
    </form>
</li>
