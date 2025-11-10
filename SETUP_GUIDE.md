# Booking System Frontend - Setup Guide

## Quick Start

### 1. Prerequisites
- Node.js 22.x or higher
- npm (comes with Node.js)
- Laravel Booking API running

### 2. Installation

```bash
# Install dependencies
npm install

# This will install all required packages including:
# - Angular 18
# - Angular Material
# - Fuse Template dependencies
# - RxJS, Tailwind CSS, etc.
```

### 3. Configuration

**Configure API URL:**

Edit `src/environments/environment.ts`:
```typescript
export const environment = {
    production: false,
    apiUrl: 'http://localhost:8000/api/v1', // ← Change this to your Laravel API URL
    apiVersion: 'v1',
    appName: 'Booking System',
    appVersion: '1.0.0',
    tokenKey: 'booking_token',
    tenantKey: 'booking_tenant',
    userKey: 'booking_user',
};
```

**For production deployment**, edit `src/environments/environment.prod.ts`:
```typescript
export const environment = {
    production: true,
    apiUrl: 'https://api.yourdomain.com/api/v1', // ← Your production API URL
    // ... rest of config
};
```

### 4. Run Development Server

```bash
npm start
```

Open browser at `http://localhost:4200`

### 5. Build for Production

```bash
npm run build
```

Output will be in `dist/fuse/` directory.

## Detailed Configuration

### Laravel API Setup

Make sure your Laravel API has CORS configured properly.

In Laravel `config/cors.php`:
```php
return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => ['http://localhost:4200'], // Add your frontend URL
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
```

### Environment Files

The application uses two environment files:

1. **Development** (`src/environments/environment.ts`)
   - Used when running `npm start`
   - Points to local API (usually `http://localhost:8000`)

2. **Production** (`src/environments/environment.prod.ts`)
   - Used when running `npm run build`
   - Points to production API

### API Connection Test

After starting the app, you can test the API connection:

1. Open browser console (F12)
2. Go to Network tab
3. Try to login
4. Check if requests are going to the correct API URL

## Available Scripts

```bash
# Start development server
npm start
# or
npm run start

# Build for production
npm run build

# Run tests
npm test

# Watch mode for development
npm run watch
```

## Project Structure Overview

```
booking-frontend/
├── src/
│   ├── app/
│   │   ├── core/                    # Core services, guards, models
│   │   │   ├── guards/              # Auth and role guards
│   │   │   ├── interceptors/        # HTTP interceptors
│   │   │   ├── models/              # TypeScript interfaces
│   │   │   └── services/            # API services
│   │   ├── modules/                 # Feature modules
│   │   │   ├── auth/                # Login, signup, etc.
│   │   │   ├── dashboard/           # Main dashboard
│   │   │   ├── booking/             # Booking management
│   │   │   ├── customer/            # Customer management
│   │   │   ├── service/             # Service management
│   │   │   ├── staff/               # Staff management
│   │   │   ├── location/            # Location management
│   │   │   └── admin/               # Admin features
│   │   ├── layout/                  # Layout components
│   │   ├── app.routes.ts            # Application routes
│   │   └── app.config.ts            # App configuration
│   ├── environments/                # Environment configs
│   ├── assets/                      # Static files
│   └── styles.scss                  # Global styles
├── package.json                     # Dependencies
└── angular.json                     # Angular config
```

## First Login

### Default Test Credentials

If your Laravel API has seeded data, you might have test users. Otherwise, you'll need to:

1. Register a new user via `/sign-up`
2. Or create a user directly in the Laravel API

### After Login

Once logged in, you'll be redirected to `/dashboard` where you can:
- View booking statistics
- See recent bookings
- Access all management features

## Common Issues & Solutions

### Issue: CORS Error

**Error Message:**
```
Access to XMLHttpRequest at 'http://localhost:8000/api/v1/auth/sign-in' 
from origin 'http://localhost:4200' has been blocked by CORS policy
```

**Solution:**
1. Check Laravel `config/cors.php`
2. Add `http://localhost:4200` to allowed origins
3. Restart Laravel server

### Issue: 401 Unauthorized

**Possible Causes:**
- Token expired
- Invalid token
- API not receiving token

**Solution:**
1. Clear localStorage: Open browser console and run `localStorage.clear()`
2. Login again
3. Check if token is being sent in request headers (Network tab)

### Issue: API URL Not Found

**Error:** 404 on API requests

**Solution:**
1. Verify API URL in `environment.ts`
2. Make sure Laravel API is running
3. Check Laravel routes with `php artisan route:list`

### Issue: Build Errors

**Error:** Module not found or compilation errors

**Solution:**
```bash
# Clear cache and reinstall
rm -rf node_modules
rm -rf .angular
npm install
npm run build
```

## Development Workflow

### 1. Start Laravel API
```bash
cd /path/to/booking_laravel_api
php artisan serve
```

### 2. Start Angular Frontend
```bash
cd /path/to/booking-frontend
npm start
```

### 3. Make Changes
- Edit files in `src/app/`
- Changes auto-reload in browser
- Check console for errors

### 4. Test Features
- Login with test user
- Navigate through different modules
- Test CRUD operations
- Check API calls in Network tab

## Deployment

### Build for Production

```bash
npm run build
```

This creates optimized files in `dist/fuse/`

### Deploy to Web Server

1. **Copy files to server:**
```bash
scp -r dist/fuse/* user@server:/var/www/html/
```

2. **Configure web server** (Nginx example):
```nginx
server {
    listen 80;
    server_name yourdomain.com;
    root /var/www/html;
    index index.html;

    location / {
        try_files $uri $uri/ /index.html;
    }
}
```

3. **Update API URL:**
Make sure `environment.prod.ts` has the correct production API URL before building.

### Deploy to Netlify/Vercel

1. Build the project: `npm run build`
2. Upload `dist/fuse` directory
3. Configure redirects for Angular routing:

**netlify.toml:**
```toml
[[redirects]]
  from = "/*"
  to = "/index.html"
  status = 200
```

**vercel.json:**
```json
{
  "rewrites": [
    { "source": "/(.*)", "destination": "/index.html" }
  ]
}
```

## Next Steps

After setup:

1. **Customize Theme**: Edit `app.config.ts` to change colors and layout
2. **Add Features**: Extend existing modules or create new ones
3. **Configure Settings**: Set up business settings via `/settings`
4. **Add Users**: Create staff and admin users via `/users`
5. **Test Booking Flow**: Create test bookings to verify everything works

## Getting Help

### Check Documentation
- `BOOKING_SYSTEM_README.md` - Complete feature documentation
- `README.md` - Original Fuse template documentation

### Debug Tips
1. Open browser console (F12)
2. Check Network tab for API calls
3. Check Console tab for JavaScript errors
4. Use Angular DevTools extension

### Common Commands
```bash
# Clear everything and start fresh
rm -rf node_modules .angular
npm install
npm start

# Check for updates
npm outdated

# Update dependencies
npm update
```

## Success Checklist

- [ ] Node.js 22.x installed
- [ ] Dependencies installed (`npm install`)
- [ ] API URL configured in `environment.ts`
- [ ] Laravel API running
- [ ] CORS configured in Laravel
- [ ] Frontend running (`npm start`)
- [ ] Can access `http://localhost:4200`
- [ ] Can login successfully
- [ ] Dashboard loads with data
- [ ] Can create/view bookings

## Support

For issues:
1. Check browser console for errors
2. Check Network tab for failed API calls
3. Verify Laravel API is responding
4. Check CORS configuration
5. Review this setup guide

Happy coding! 🚀
