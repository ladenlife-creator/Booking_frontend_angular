/* eslint-disable */
import { FuseNavigationItem } from '@fuse/components/navigation';

export const defaultNavigation: FuseNavigationItem[] = [
    // Dashboard
    {
        id   : 'dashboard',
        title: 'Dashboard',
        type : 'basic',
        icon : 'heroicons_outline:home',
        link : '/dashboard'
    },
    
    // Bookings
    {
        id   : 'bookings',
        title: 'Reservas',
        type : 'collapsable',
        icon : 'heroicons_outline:calendar',
        children: [
            {
                id   : 'bookings.list',
                title: 'Lista de Reservas',
                type : 'basic',
                link : '/bookings'
            },
            {
                id   : 'bookings.create',
                title: 'Nova Reserva',
                type : 'basic',
                link : '/bookings/create'
            },
            {
                id   : 'bookings.calendar',
                title: 'Calendário',
                type : 'basic',
                link : '/bookings/calendar'
            }
        ]
    },

    // Customers
    {
        id   : 'customers',
        title: 'Clientes',
        type : 'collapsable',
        icon : 'heroicons_outline:users',
        children: [
            {
                id   : 'customers.list',
                title: 'Lista de Clientes',
                type : 'basic',
                link : '/customers'
            },
            {
                id   : 'customers.create',
                title: 'Novo Cliente',
                type : 'basic',
                link : '/customers/create'
            }
        ]
    },

    // Services
    {
        id   : 'services',
        title: 'Serviços',
        type : 'collapsable',
        icon : 'heroicons_outline:wrench-screwdriver',
        children: [
            {
                id   : 'services.list',
                title: 'Lista de Serviços',
                type : 'basic',
                link : '/services'
            },
            {
                id   : 'services.create',
                title: 'Novo Serviço',
                type : 'basic',
                link : '/services/create'
            }
        ]
    },

    // Staff
    {
        id   : 'staff',
        title: 'Funcionários',
        type : 'collapsable',
        icon : 'heroicons_outline:user-group',
        children: [
            {
                id   : 'staff.list',
                title: 'Lista de Funcionários',
                type : 'basic',
                link : '/staff'
            },
            {
                id   : 'staff.create',
                title: 'Novo Funcionário',
                type : 'basic',
                link : '/staff/create'
            }
        ]
    },

    // Locations
    {
        id   : 'locations',
        title: 'Locais',
        type : 'collapsable',
        icon : 'heroicons_outline:map-pin',
        children: [
            {
                id   : 'locations.list',
                title: 'Lista de Locais',
                type : 'basic',
                link : '/locations'
            },
            {
                id   : 'locations.create',
                title: 'Novo Local',
                type : 'basic',
                link : '/locations/create'
            }
        ]
    },

    // Schedule
    {
        id   : 'schedule',
        title: 'Horários',
        type : 'basic',
        icon : 'heroicons_outline:clock',
        link : '/schedule'
    },

    // Admin Items
    {
        id   : 'admin.settings',
        title: 'Configurações',
        type : 'basic',
        icon : 'heroicons_outline:cog-6-tooth',
        link : '/settings'
    },
    {
        id   : 'admin.users',
        title: 'Gestão de Utilizadores',
        type : 'collapsable',
        icon : 'heroicons_outline:user-plus',
        children: [
            {
                id   : 'admin.users.list',
                title: 'Lista de Utilizadores',
                type : 'basic',
                link : '/users'
            },
            {
                id   : 'admin.users.create',
                title: 'Novo Utilizador',
                type : 'basic',
                link : '/users/create'
            }
        ]
    },
    {
        id   : 'admin.tenants',
        title: 'Tenants',
        type : 'basic',
        icon : 'heroicons_outline:building-office',
        link : '/admin/tenants'
    }
];

export const compactNavigation: FuseNavigationItem[] = [
    {
        id   : 'dashboard',
        title: 'Dashboard',
        type : 'basic',
        icon : 'heroicons_outline:home',
        link : '/dashboard'
    },
    {
        id   : 'bookings',
        title: 'Reservas',
        type : 'basic',
        icon : 'heroicons_outline:calendar',
        link : '/bookings'
    },
    {
        id   : 'customers',
        title: 'Clientes',
        type : 'basic',
        icon : 'heroicons_outline:users',
        link : '/customers'
    },
    {
        id   : 'services',
        title: 'Serviços',
        type : 'basic',
        icon : 'heroicons_outline:wrench-screwdriver',
        link : '/services'
    },
    {
        id   : 'staff',
        title: 'Funcionários',
        type : 'basic',
        icon : 'heroicons_outline:user-group',
        link : '/staff'
    },
    {
        id   : 'locations',
        title: 'Locais',
        type : 'basic',
        icon : 'heroicons_outline:map-pin',
        link : '/locations'
    }
];

export const futuristicNavigation: FuseNavigationItem[] = [
    {
        id   : 'dashboard',
        title: 'Dashboard',
        type : 'basic',
        icon : 'heroicons_outline:home',
        link : '/dashboard'
    },
    {
        id   : 'bookings',
        title: 'Reservas',
        type : 'basic',
        icon : 'heroicons_outline:calendar',
        link : '/bookings'
    },
    {
        id   : 'customers',
        title: 'Clientes',
        type : 'basic',
        icon : 'heroicons_outline:users',
        link : '/customers'
    },
    {
        id   : 'services',
        title: 'Serviços',
        type : 'basic',
        icon : 'heroicons_outline:wrench-screwdriver',
        link : '/services'
    },
    {
        id   : 'staff',
        title: 'Funcionários',
        type : 'basic',
        icon : 'heroicons_outline:user-group',
        link : '/staff'
    },
    {
        id   : 'locations',
        title: 'Locais',
        type : 'basic',
        icon : 'heroicons_outline:map-pin',
        link : '/locations'
    }
];

export const horizontalNavigation: FuseNavigationItem[] = [
    {
        id   : 'dashboard',
        title: 'Dashboard',
        type : 'basic',
        icon : 'heroicons_outline:home',
        link : '/dashboard'
    },
    {
        id   : 'bookings',
        title: 'Reservas',
        type : 'basic',
        icon : 'heroicons_outline:calendar',
        link : '/bookings'
    },
    {
        id   : 'customers',
        title: 'Clientes',
        type : 'basic',
        icon : 'heroicons_outline:users',
        link : '/customers'
    },
    {
        id   : 'services',
        title: 'Serviços',
        type : 'basic',
        icon : 'heroicons_outline:wrench-screwdriver',
        link : '/services'
    },
    {
        id   : 'staff',
        title: 'Funcionários',
        type : 'basic',
        icon : 'heroicons_outline:user-group',
        link : '/staff'
    },
    {
        id   : 'locations',
        title: 'Locais',
        type : 'basic',
        icon : 'heroicons_outline:map-pin',
        link : '/locations'
    }
];
