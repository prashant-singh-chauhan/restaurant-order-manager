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
    <li><a href="{{ route('reviews') }}" @class(['active' => request()->routeIs('reviews')])>Reviews</a></li>
    <li><a href="{{ route('analytics') }}" @class(['active' => request()->routeIs('analytics')])>Analytics</a></li>
    <li><a href="{{ route('reports.z') }}" @class(['active' => request()->routeIs('reports.z')])>Z-Report</a></li>
    <li><a href="{{ route('billing') }}" @class(['active' => request()->routeIs('billing')])>Billing</a></li>
    <li><a href="{{ route('privacy') }}" @class(['active' => request()->routeIs('privacy')])>Privacy</a></li>
    <li><a href="{{ route('onboarding') }}" @class(['active' => request()->routeIs('onboarding')])>Setup</a></li>
@endrole

@role('owner')
    <li><a href="{{ route('outlets') }}" @class(['active' => request()->routeIs('outlets')])>Outlets</a></li>
    <li><a href="{{ route('staff') }}" @class(['active' => request()->routeIs('staff')])>Staff</a></li>
@endrole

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
    <li><a href="{{ route('dashboard.admin') }}" @class(['active' => request()->routeIs('dashboard.admin')])>Tenants</a></li>
@endrole

<li class="mt-6">
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="w-full text-left text-error">Sign out</button>
    </form>
</li>
