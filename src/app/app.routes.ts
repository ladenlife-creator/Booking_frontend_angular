import { Route } from '@angular/router';
import { initialDataResolver } from 'app/app.resolvers';
import { LayoutComponent } from 'app/layout/layout.component';
import { authGuard } from './core/guards/auth.guard';
import { roleGuard } from './core/guards/role.guard';

export const appRoutes: Route[] = [
    // Redirect empty path to '/dashboard'
    { path: '', pathMatch: 'full', redirectTo: 'dashboard' },

    // Redirect signed-in user to the '/dashboard'
    { path: 'signed-in-redirect', pathMatch: 'full', redirectTo: 'dashboard' },

    // Auth routes for guests
    {
        path: '',
        component: LayoutComponent,
        data: {
            layout: 'empty',
        },
        children: [
            {
                path: 'confirmation-required',
                loadChildren: () =>
                    import(
                        'app/modules/auth/confirmation-required/confirmation-required.routes'
                    ),
            },
            {
                path: 'forgot-password',
                loadChildren: () =>
                    import('app/modules/auth/forgot-password/forgot-password.routes'),
            },
            {
                path: 'reset-password',
                loadChildren: () =>
                    import('app/modules/auth/reset-password/reset-password.routes'),
            },
            {
                path: 'sign-in',
                loadChildren: () =>
                    import('app/modules/auth/sign-in/sign-in.routes'),
            },
            {
                path: 'sign-up',
                loadChildren: () =>
                    import('app/modules/auth/sign-up/sign-up.routes'),
            },
        ],
    },

    // Auth routes for authenticated users
    {
        path: '',
        canActivate: [authGuard],
        component: LayoutComponent,
        data: {
            layout: 'empty',
        },
        children: [
            {
                path: 'sign-out',
                loadChildren: () =>
                    import('app/modules/auth/sign-out/sign-out.routes'),
            },
            {
                path: 'unlock-session',
                loadChildren: () =>
                    import('app/modules/auth/unlock-session/unlock-session.routes'),
            },
        ],
    },

    // Public routes
    {
        path: '',
        component: LayoutComponent,
        data: {
            layout: 'empty',
        },
        children: [
            {
                path: 'home',
                loadChildren: () =>
                    import('app/modules/landing/home/home.routes'),
            },
        ],
    },

    // Protected routes
    {
        path: '',
        canActivate: [authGuard],
        component: LayoutComponent,
        resolve: {
            initialData: initialDataResolver,
        },
        children: [
            // Dashboard
            {
                path: 'dashboard',
                loadComponent: () =>
                    import('./modules/dashboard/dashboard.component').then(
                        (m) => m.DashboardComponent
                    ),
            },

            // Bookings
            {
                path: 'bookings',
                children: [
                    {
                        path: '',
                        loadComponent: () =>
                            import(
                                './modules/booking/list/booking-list.component'
                            ).then((m) => m.BookingListComponent),
                    },
                    {
                        path: 'select-staff',
                        loadComponent: () =>
                            import(
                                './modules/booking/select-staff/booking-select-staff.component'
                            ).then((m) => m.BookingSelectStaffComponent),
                    },
                    {
                        path: 'select-time',
                        loadComponent: () =>
                            import(
                                './modules/booking/select-time/booking-select-time.component'
                            ).then((m) => m.BookingSelectTimeComponent),
                    },
                    {
                        path: 'create',
                        loadComponent: () =>
                            import(
                                './modules/booking/create/booking-create.component'
                            ).then((m) => m.BookingCreateComponent),
                    },
                    {
                        path: ':id',
                        loadComponent: () =>
                            import(
                                './modules/booking/detail/booking-detail.component'
                            ).then((m) => m.BookingDetailComponent),
                    },
                ],
            },

            // Customers
            {
                path: 'customers',
                children: [
                    {
                        path: '',
                        loadComponent: () =>
                            import(
                                './modules/customer/list/customer-list.component'
                            ).then((m) => m.CustomerListComponent),
                    },
                    {
                        path: 'create',
                        loadComponent: () =>
                            import(
                                './modules/customer/create/customer-create.component'
                            ).then((m) => m.CustomerCreateComponent),
                    },
                    {
                        path: ':id',
                        loadComponent: () =>
                            import(
                                './modules/customer/detail/customer-detail.component'
                            ).then((m) => m.CustomerDetailComponent),
                    },
                ],
            },

            // Services
            {
                path: 'services',
                children: [
                    {
                        path: '',
                        loadComponent: () =>
                            import(
                                './modules/service/list/service-list.component'
                            ).then((m) => m.ServiceListComponent),
                    },
                    {
                        path: 'create',
                        loadComponent: () =>
                            import(
                                './modules/service/create/service-create.component'
                            ).then((m) => m.ServiceCreateComponent),
                    },
                    {
                        path: ':id',
                        loadComponent: () =>
                            import(
                                './modules/service/detail/service-detail.component'
                            ).then((m) => m.ServiceDetailComponent),
                    },
                ],
            },

            // Staff
            {
                path: 'staff',
                children: [
                    {
                        path: '',
                        loadComponent: () =>
                            import('./modules/staff/list/staff-list.component').then(
                                (m) => m.StaffListComponent
                            ),
                    },
                    {
                        path: 'create',
                        loadComponent: () =>
                            import(
                                './modules/staff/create/staff-create.component'
                            ).then((m) => m.StaffCreateComponent),
                    },
                    {
                        path: ':id',
                        loadComponent: () =>
                            import(
                                './modules/staff/detail/staff-detail.component'
                            ).then((m) => m.StaffDetailComponent),
                    },
                ],
            },

            // Schedule
            {
                path: 'schedule',
                loadComponent: () =>
                    import('./modules/schedule/schedule.component').then(
                        (m) => m.ScheduleComponent
                    ),
            },

            // Locations
            {
                path: 'locations',
                children: [
                    {
                        path: '',
                        loadComponent: () =>
                            import(
                                './modules/location/list/location-list.component'
                            ).then((m) => m.LocationListComponent),
                    },
                    {
                        path: 'create',
                        loadComponent: () =>
                            import(
                                './modules/location/create/location-create.component'
                            ).then((m) => m.LocationCreateComponent),
                    },
                    {
                        path: ':id',
                        loadComponent: () =>
                            import(
                                './modules/location/detail/location-detail.component'
                            ).then((m) => m.LocationDetailComponent),
                    },
                ],
            },

            // Settings (Admin/Owner only)
            {
                path: 'settings',
                canActivate: [roleGuard],
                data: { roles: ['admin', 'owner'] },
                loadComponent: () =>
                    import('./modules/admin/settings/settings.component').then(
                        (m) => m.SettingsComponent
                    ),
            },

            // Debug route (temporary)
            {
                path: 'debug',
                loadComponent: () =>
                    import('./modules/admin/debug/debug.component').then(
                        (m) => m.DebugComponent
                    ),
            },

            // Users Management (Admin/Owner only)
            {
                path: 'users',
                canActivate: [roleGuard],
                data: { roles: ['admin', 'owner'] },
                children: [
                    {
                        path: '',
                        loadComponent: () =>
                            import(
                                './modules/admin/users/user-list.component'
                            ).then((m) => m.UserListComponent),
                    },
                    {
                        path: 'create',
                        loadComponent: () =>
                            import(
                                './modules/admin/users/user-create.component'
                            ).then((m) => m.UserCreateComponent),
                    },
                    {
                        path: ':id',
                        loadComponent: () =>
                            import(
                                './modules/admin/users/user-detail.component'
                            ).then((m) => m.UserDetailComponent),
                    },
                ],
            },

            // Super Admin routes
            {
                path: 'admin',
                canActivate: [roleGuard],
                data: { roles: ['superadmin'] },
                children: [
                    {
                        path: 'dashboard',
                        loadComponent: () =>
                            import(
                                './modules/admin/dashboard/admin-dashboard.component'
                            ).then((m) => m.AdminDashboardComponent),
                    },
                    {
                        path: 'tenants',
                        children: [
                            {
                                path: '',
                                loadComponent: () =>
                                    import(
                                        './modules/admin/tenants/tenant-list.component'
                                    ).then((m) => m.TenantListComponent),
                            },
                            {
                                path: ':id',
                                loadComponent: () =>
                                    import(
                                        './modules/admin/tenants/tenant-detail.component'
                                    ).then((m) => m.TenantDetailComponent),
                            },
                        ],
                    },
                ],
            },

            // Example route (can be removed)
            {
                path: 'example',
                loadChildren: () =>
                    import('app/modules/admin/example/example.routes'),
            },
        ],
    },

    // 404 & Catch all
    {
        path: 'unauthorized',
        pathMatch: 'full',
        loadComponent: () =>
            import('./modules/admin/unauthorized/unauthorized.component').then(
                (m) => m.UnauthorizedComponent
            ),
    },
    {
        path: '404-not-found',
        pathMatch: 'full',
        loadComponent: () =>
            import('./modules/error/error-404/error-404.component').then(
                (m) => m.Error404Component
            ),
    },
    { path: '**', redirectTo: '404-not-found' },
];
