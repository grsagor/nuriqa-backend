<div id="layoutSidenav_nav">
    <nav class="sb-sidenav accordion sb-sidenav-dark" id="sidenavAccordion">
        <div class="sb-sidenav-menu">
            <div class="nav">
                <div class="sb-sidenav-menu-heading">Core</div>
                <a class="nav-link {{ Request::segment(2) == 'dashboard' ? 'active' : '' }}" href="{{ route('admin.dashboard.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-tachometer-alt"></i></div>
                    Dashboard
                </a>
                <a class="nav-link {{ request()->routeIs('admin.platform-settings.*') ? 'active' : '' }}" href="{{ route('admin.platform-settings.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-percentage"></i></div>
                    Buyer protection fee
                </a>

                <div class="sb-sidenav-menu-heading">Users</div>
                {{-- <a class="nav-link {{ Request::segment(2) == 'languages' ? 'active' : '' }}" href="{{ route('admin.languages.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-language"></i></div>
                    Languages
                </a> --}}
                <a class="nav-link {{ Request::segment(2) == 'roles' ? 'active' : '' }}" href="{{ route('admin.roles.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-user-tag"></i></div>
                    Roles
                </a>
                <a class="nav-link {{ Request::segment(2) == 'users' ? 'active' : '' }}" href="{{ route('admin.users.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-user"></i></div>
                    Users
                </a>

                {{-- User Management Started --}}
                {{-- <a class="nav-link" href="#" data-bs-toggle="collapse" data-bs-target="#collapseUsers"
                    aria-expanded="{{ in_array(Request::segment(2), ['roles', 'users']) ? 'true' : 'false' }}" aria-controls="collapseUsers">
                    <div class="sb-nav-link-icon"><i class="fas fa-columns"></i></div>
                    Users
                    <div class="sb-sidenav-collapse-arrow"><i class="fas fa-angle-down"></i></div>
                </a>
                <div class="collapse {{ in_array(Request::segment(2), ['roles', 'users']) ? 'show' : '' }}" id="collapseUsers" aria-labelledby="headingOne"
                    data-bs-parent="#sidenavAccordion">
                    <nav class="sb-sidenav-menu-nested nav">
                        <a class="nav-link {{ Request::segment(2) == 'roles' ? 'active' : '' }}" href="{{ route('admin.roles.index') }}">Role Management</a>
                        <a class="nav-link {{ Request::segment(2) == 'users' ? 'active' : '' }}" href="{{ route('admin.users.index') }}">User Management</a>
                    </nav>
                </div> --}}
                {{-- User Management Ended --}}

                <div class="sb-sidenav-menu-heading">Products</div>
                {{-- <a class="nav-link {{ Request::segment(2) == 'brands' ? 'active' : '' }}" href="{{ route('admin.brands.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-tag"></i></div>
                    Brands
                </a> --}}
                <a class="nav-link {{ Request::segment(2) == 'conditions' ? 'active' : '' }}" href="{{ route('admin.conditions.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-check-circle"></i></div>
                    Conditions
                </a>
                <a class="nav-link {{ Request::segment(2) == 'categories' ? 'active' : '' }}" href="{{ route('admin.categories.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-layer-group"></i></div>
                    Categories
                </a>
                <a class="nav-link {{ Request::segment(2) == 'sizes' ? 'active' : '' }}" href="{{ route('admin.sizes.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-ruler"></i></div>
                    Sizes
                </a>
                <a class="nav-link {{ request()->routeIs('admin.products.index') ? 'active' : '' }}" href="{{ route('admin.products.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-boxes"></i></div>
                    All products
                </a>
                <a class="nav-link {{ request()->routeIs('admin.products.merchandise.index') ? 'active' : '' }}" href="{{ route('admin.products.merchandise.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-shopping-bag"></i></div>
                    Origin products
                </a>
                <a class="nav-link {{ request()->routeIs('admin.products.hajra.index') ? 'active' : '' }}" href="{{ route('admin.products.hajra.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-store"></i></div>
                    Hajra products
                </a>

                <div class="sb-sidenav-menu-heading">Orders & Requests</div>
                <a class="nav-link {{ Request::segment(2) == 'sponsor-requests' ? 'active' : '' }}" href="{{ route('admin.sponsor-requests.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-gift"></i></div>
                    Sponsor Requests
                </a>
                <a class="nav-link {{ Request::segment(2) == 'transactions' ? 'active' : '' }}" href="{{ route('admin.transactions.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-shopping-cart"></i></div>
                    Transactions
                </a>
                <a class="nav-link {{ Request::segment(2) == 'merchandise-transactions' ? 'active' : '' }}" href="{{ route('admin.merchandise-transactions.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-shopping-bag"></i></div>
                    Origin Transactions
                </a>
                <a class="nav-link {{ Request::segment(2) == 'hajra-transactions' ? 'active' : '' }}" href="{{ route('admin.hajra-transactions.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-store"></i></div>
                    Hajra Transactions
                </a>
                <a class="nav-link {{ Request::segment(2) == 'wallets' ? 'active' : '' }}" href="{{ route('admin.wallets.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-wallet"></i></div>
                    Wallets
                </a>
                <a class="nav-link {{ Request::segment(2) == 'withdrawals' ? 'active' : '' }}" href="{{ route('admin.withdrawals.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-money-bill-wave"></i></div>
                    Withdrawals
                </a>
                <a class="nav-link {{ Request::segment(2) == 'join-us-applications' ? 'active' : '' }}" href="{{ route('admin.join-us-applications.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-user-plus"></i></div>
                    Join Us Applications
                </a>

                <div class="sb-sidenav-menu-heading">Affiliates</div>
                @php($pendingAffiliates = \App\Models\Affiliate::where('status', 'pending')->count())
                @foreach ([
                    ['index', 'fa-handshake', 'Affiliates'],
                    ['commissions', 'fa-coins', 'Commissions'],
                    ['payouts', 'fa-money-check', 'Affiliate payments'],
                    ['rates', 'fa-percent', 'Commission rates'],
                    ['reports', 'fa-chart-line', 'Affiliate reports'],
                ] as [$page, $icon, $label])
                    <a class="nav-link {{ request()->routeIs('admin.affiliates.'.$page) ? 'active' : '' }}" href="{{ route('admin.affiliates.'.$page) }}">
                        <div class="sb-nav-link-icon"><i class="fas {{ $icon }}"></i></div>
                        {{ $label }}
                        @if($page === 'index' && $pendingAffiliates > 0)<span class="badge bg-warning text-dark ms-2">{{ $pendingAffiliates }}</span>@endif
                    </a>
                @endforeach

                <div class="sb-sidenav-menu-heading">Communications</div>
                <a class="nav-link {{ Request::segment(2) == 'contacts' ? 'active' : '' }}" href="{{ route('admin.contacts.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-envelope"></i></div>
                    Contact Messages
                </a>
                @php($pendingTraders = \App\Models\TraderVerification::where('status', 'pending')->count())
                <a class="nav-link {{ Request::segment(2) == 'trader-verifications' ? 'active' : '' }}" href="{{ route('admin.trader-verifications.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-user-check"></i></div>
                    Trader verifications
                    @if($pendingTraders > 0)<span class="badge bg-warning text-dark ms-2">{{ $pendingTraders }}</span>@endif
                </a>
                <a class="nav-link {{ Request::segment(2) == 'seller-reports' ? 'active' : '' }}" href="{{ route('admin.seller-reports.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-flag"></i></div>
                    Seller reports
                </a>
                <a class="nav-link {{ Request::segment(2) == 'support-cases' ? 'active' : '' }}" href="{{ route('admin.support-cases.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-life-ring"></i></div>
                    Support cases
                </a>
                <a class="nav-link {{ Request::segment(2) == 'newsletter-subscribers' ? 'active' : '' }}" href="{{ route('admin.newsletter-subscribers.index') }}">
                    <div class="sb-nav-link-icon"><i class="fas fa-paper-plane"></i></div>
                    Newsletter subscribers
                </a>

                {{-- <div class="sb-sidenav-menu-heading">Interface</div>
                <a class="nav-link collapsed" href="#" data-bs-toggle="collapse" data-bs-target="#collapseLayouts"
                    aria-expanded="false" aria-controls="collapseLayouts">
                    <div class="sb-nav-link-icon"><i class="fas fa-columns"></i></div>
                    Layouts
                    <div class="sb-sidenav-collapse-arrow"><i class="fas fa-angle-down"></i></div>
                </a>
                <div class="collapse" id="collapseLayouts" aria-labelledby="headingOne"
                    data-bs-parent="#sidenavAccordion">
                    <nav class="sb-sidenav-menu-nested nav">
                        <a class="nav-link" href="layout-static.html">Static Navigation</a>
                        <a class="nav-link" href="layout-sidenav-light.html">Light Sidenav</a>
                    </nav>
                </div>
                <a class="nav-link collapsed" href="#" data-bs-toggle="collapse" data-bs-target="#collapsePages"
                    aria-expanded="false" aria-controls="collapsePages">
                    <div class="sb-nav-link-icon"><i class="fas fa-book-open"></i></div>
                    Pages
                    <div class="sb-sidenav-collapse-arrow"><i class="fas fa-angle-down"></i></div>
                </a>
                <div class="collapse" id="collapsePages" aria-labelledby="headingTwo"
                    data-bs-parent="#sidenavAccordion">
                    <nav class="sb-sidenav-menu-nested nav accordion" id="sidenavAccordionPages">
                        <a class="nav-link collapsed" href="#" data-bs-toggle="collapse"
                            data-bs-target="#pagesCollapseAuth" aria-expanded="false" aria-controls="pagesCollapseAuth">
                            Authentication
                            <div class="sb-sidenav-collapse-arrow"><i class="fas fa-angle-down"></i></div>
                        </a>
                        <div class="collapse" id="pagesCollapseAuth" aria-labelledby="headingOne"
                            data-bs-parent="#sidenavAccordionPages">
                            <nav class="sb-sidenav-menu-nested nav">
                                <a class="nav-link" href="login.html">Login</a>
                                <a class="nav-link" href="register.html">Register</a>
                                <a class="nav-link" href="password.html">Forgot Password</a>
                            </nav>
                        </div>
                        <a class="nav-link collapsed" href="#" data-bs-toggle="collapse"
                            data-bs-target="#pagesCollapseError" aria-expanded="false"
                            aria-controls="pagesCollapseError">
                            Error
                            <div class="sb-sidenav-collapse-arrow"><i class="fas fa-angle-down"></i></div>
                        </a>
                        <div class="collapse" id="pagesCollapseError" aria-labelledby="headingOne"
                            data-bs-parent="#sidenavAccordionPages">
                            <nav class="sb-sidenav-menu-nested nav">
                                <a class="nav-link" href="401.html">401 Page</a>
                                <a class="nav-link" href="404.html">404 Page</a>
                                <a class="nav-link" href="500.html">500 Page</a>
                            </nav>
                        </div>
                    </nav>
                </div>
                <div class="sb-sidenav-menu-heading">Addons</div>
                <a class="nav-link" href="charts.html">
                    <div class="sb-nav-link-icon"><i class="fas fa-chart-area"></i></div>
                    Charts
                </a>
                <a class="nav-link" href="tables.html">
                    <div class="sb-nav-link-icon"><i class="fas fa-table"></i></div>
                    Tables
                </a> --}}
            </div>
        </div>
        <div class="sb-sidenav-footer">
            <div class="small">Logged in as:</div>
            {{ Auth::user()->name }}
        </div>
    </nav>
</div>
