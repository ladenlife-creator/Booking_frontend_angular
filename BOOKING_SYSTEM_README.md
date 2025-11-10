# Booking System Frontend

Angular frontend application for the Laravel Booking API, built with Fuse Admin Template v20.0.0.

## Features

- **Complete Booking Management**: Create, view, edit, and manage bookings
- **Customer Management**: Track customer information, history, and addresses
- **Service Management**: Manage services and service categories
- **Staff Management**: Handle staff members, schedules, and performance
- **Location Management**: Manage multiple business locations
- **Dashboard**: Comprehensive overview with statistics and recent activity
- **User Management**: Role-based access control with admin features
- **Multi-tenant Support**: Support for multiple tenants with tenant switching
- **Responsive Design**: Mobile-friendly interface using Material Design

## Technology Stack

- **Angular 18**: Modern web application framework
- **Angular Material**: UI component library
- **Fuse Template**: Premium admin template
- **RxJS**: Reactive programming
- **TypeScript**: Type-safe development
- **Tailwind CSS**: Utility-first CSS framework

## Prerequisites

- Node.js 22.x or higher
- npm or pnpm package manager
- Laravel Booking API backend running

## Installation

1. Install dependencies:
```bash
npm install
```

2. Configure the API endpoint:

Edit `src/environments/environment.ts`:
```typescript
export const environment = {
    production: false,
    apiUrl: 'http://localhost:8000/api/v1', // Change to your API URL
};
```

For production, edit `src/environments/environment.prod.ts`:
```typescript
export const environment = {
    production: true,
    apiUrl: 'https://api.yourdomain.com/api/v1', // Your production API URL
};
```

## Development

Start the development server:
```bash
npm start
```

Navigate to `http://localhost:4200/`

## Build

Build for production:
```bash
npm run build
```

Build artifacts will be in `dist/` directory.

## Project Structure

```
src/app/
├── core/
│   ├── guards/              # Route guards (auth, role)
│   ├── interceptors/        # HTTP interceptors (auth, error)
│   ├── models/              # TypeScript models
│   └── services/            # API services
├── modules/
│   ├── auth/                # Authentication
│   ├── dashboard/           # Dashboard
│   ├── booking/             # Booking management
│   ├── customer/            # Customer management
│   ├── service/             # Service management
│   ├── staff/               # Staff management
│   ├── location/            # Location management
│   └── admin/               # Admin features
└── layout/                  # Layout components
```

## API Services

All services are in `src/app/core/services/`:

- **AuthService**: Authentication and user management
- **BookingService**: Booking CRUD and operations
- **CustomerService**: Customer management
- **ServiceService**: Service and category management
- **StaffService**: Staff and schedule management
- **LocationService**: Location management
- **DashboardService**: Dashboard data
- **SettingsService**: Application settings
- **UserManagementService**: Users, roles, permissions
- **AdminService**: Super admin operations
- **PublicTenantService**: Public tenant data

## Authentication

JWT token-based authentication:
1. Login via `/sign-in`
2. Token stored in localStorage
3. Auto-attached to requests via interceptor
4. Auto-handled token expiration

## User Roles

- **superadmin**: Full system access
- **owner**: Full tenant access
- **admin**: Tenant administration
- **professional**: Staff member access
- **user**: Basic access

## Main Routes

### Public
- `/sign-in` - Login
- `/sign-up` - Registration
- `/forgot-password` - Password recovery

### Protected
- `/dashboard` - Main dashboard
- `/bookings` - Booking management
- `/customers` - Customer management
- `/services` - Service management
- `/staff` - Staff management
- `/locations` - Location management
- `/settings` - Settings (admin/owner)
- `/users` - User management (admin/owner)
- `/admin` - Super admin area (superadmin)

## API Endpoints Integration

The frontend consumes ALL Laravel Booking API endpoints:

### Authentication (11 endpoints)
- POST `/auth/sign-in`
- POST `/auth/create-user`
- POST `/auth/logout`
- POST `/auth/refresh`
- POST `/auth/me`
- POST `/auth/validate-token`
- POST `/auth/forgot-password`
- POST `/auth/reset-password`
- GET `/auth/tenants`
- POST `/auth/switch-tenant`
- POST `/auth/change-password`

### Bookings (20+ endpoints)
- Full CRUD operations
- Booking status management (confirm, cancel, complete, no-show)
- Available slots
- Calendar data
- Statistics and reporting

### Customers (10+ endpoints)
- Full CRUD operations
- Customer addresses
- Booking history
- Customer statistics

### Services (15+ endpoints)
- Service CRUD
- Service categories
- Staff assignments
- Availability checks

### Staff (15+ endpoints)
- Staff CRUD
- Schedule management
- Performance metrics
- Utilization data

### Locations (10+ endpoints)
- Location CRUD
- Staff and service assignments
- Availability
- Statistics

### Dashboard (5+ endpoints)
- Context and notifications
- Tenant statistics
- Staff dashboard
- Performance data

### Settings (10+ endpoints)
- Business settings
- Booking settings
- Notification settings
- Integration settings

### User Management (15+ endpoints)
- Users CRUD
- Roles and permissions
- Bulk operations
- User invitations

### Admin (10+ endpoints)
- Admin dashboard
- Tenant management
- System-wide user management
- System settings

### Public Routes (10+ endpoints)
- Public tenant information
- Public booking creation
- Available slots
- Service browsing

**Total: 130+ API endpoints integrated**

## Configuration

### Environment Variables

`src/environments/environment.ts`:
```typescript
export const environment = {
    production: false,
    apiUrl: 'http://localhost:8000/api/v1',
    apiVersion: 'v1',
    appName: 'Booking System',
    appVersion: '1.0.0',
    tokenKey: 'booking_token',
    tenantKey: 'booking_tenant',
    userKey: 'booking_user',
};
```

### Theme Customization

Edit `src/app/app.config.ts`:
```typescript
fuse: {
    theme: 'theme-default', // Options: theme-brand, theme-teal, theme-rose, theme-purple, theme-amber
    scheme: 'light', // or 'dark'
}
```

## HTTP Interceptors

### Auth Interceptor
- Automatically adds JWT token to all requests
- Adds tenant ID header when available

### Error Interceptor
- Handles 401 (unauthorized) - redirects to login
- Handles 403 (forbidden) - shows error
- Handles 404 (not found) - logs error
- Handles 422 (validation) - displays validation errors
- Handles 5xx (server errors) - shows error message

## Guards

### authGuard
Protects routes requiring authentication

### roleGuard
Protects routes requiring specific roles
```typescript
{
    path: 'settings',
    canActivate: [roleGuard],
    data: { roles: ['admin', 'owner'] }
}
```

## Models

Complete TypeScript interfaces for:
- User, Role, Permission, Tenant
- Booking, BookingStatus, PaymentStatus
- Customer, CustomerAddress
- Service, ServiceCategory
- Staff, Location, Schedule
- Dashboard statistics
- Settings (Business, Booking, Notification, Integration)
- API responses (paginated, errors, validation)

## Development Tips

### Adding New Features
1. Create model in `core/models/`
2. Create service in `core/services/`
3. Create component in `modules/`
4. Add route in `app.routes.ts`

### API Service Pattern
```typescript
getItems(params?: any): Observable<any> {
    let httpParams = new HttpParams();
    if (params) {
        Object.keys(params).forEach(key => {
            httpParams = httpParams.set(key, params[key]);
        });
    }
    return this.http.get(`${this.apiUrl}/items`, { params: httpParams });
}
```

## Troubleshooting

### CORS Issues
Configure Laravel API `config/cors.php`:
```php
'allowed_origins' => ['http://localhost:4200'],
'allowed_methods' => ['*'],
'allowed_headers' => ['*'],
```

### Build Errors
```bash
rm -rf node_modules .angular
npm install
npm run build
```

### Authentication Issues
1. Check API URL in environment files
2. Verify Laravel API is running
3. Check browser console for errors
4. Verify JWT token in localStorage

## Production Deployment

1. Update `environment.prod.ts` with production API URL
2. Build: `npm run build`
3. Deploy `dist/fuse` directory to web server
4. Configure web server for Angular routing (redirect all to index.html)

### Nginx Configuration Example
```nginx
location / {
    try_files $uri $uri/ /index.html;
}
```

## Testing

```bash
# Unit tests
npm test

# E2E tests
npm run e2e
```

## Performance

- Lazy loading for all feature modules
- HTTP interceptors for efficient request handling
- RxJS for reactive data management
- Angular Material for optimized UI components

## Security

- JWT token authentication
- Role-based access control
- HTTP-only cookies support
- XSS protection via Angular sanitization
- CSRF protection via Laravel API

## Browser Support

- Chrome (latest)
- Firefox (latest)
- Safari (latest)
- Edge (latest)

## Version Information

- **Frontend**: 1.0.0
- **Angular**: 18.0.1
- **Fuse Template**: 20.0.0
- **API Version**: v1
- **Node**: 22.x
- **TypeScript**: 5.4.5

## License

Fuse Admin Template requires a valid ThemeForest license.

## Support & Documentation

- **Angular**: https://angular.io/docs
- **Fuse Template**: https://themeforest.net/user/srcn
- **Material Design**: https://material.angular.io
- **Tailwind CSS**: https://tailwindcss.com

## Credits

- **Template**: Fuse Angular Admin Template
- **Framework**: Angular Team
- **UI Library**: Angular Material
- **Icons**: Material Icons
