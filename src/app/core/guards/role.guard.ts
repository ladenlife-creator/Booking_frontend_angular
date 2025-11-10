import { inject } from '@angular/core';
import { Router, CanActivateFn } from '@angular/router';
import { AuthService } from '../services/auth.service';

export const roleGuard: CanActivateFn = (route, state) => {
    const authService = inject(AuthService);
    const router = inject(Router);

    const currentUser = authService.getCurrentUser();
    const requiredRoles = route.data['roles'] as string[];

    console.log('Role Guard - Current User:', currentUser);
    console.log('Role Guard - Required Roles:', requiredRoles);
    console.log('Role Guard - Route:', route.url);

    if (!currentUser) {
        console.log('Role Guard - No current user, redirecting to sign-in');
        router.navigate(['/sign-in']);
        return false;
    }

    if (!requiredRoles || requiredRoles.length === 0) {
        console.log('Role Guard - No roles required, allowing access');
        return true;
    }

    // Check user role (single role)
    if (currentUser.role) {
        console.log('Role Guard - User role:', currentUser.role);
        if (requiredRoles.includes(currentUser.role)) {
            console.log('Role Guard - Access granted by single role');
            return true;
        }
    }

    // Check user roles (multiple roles)
    if (currentUser.roles && Array.isArray(currentUser.roles)) {
        console.log('Role Guard - User roles:', currentUser.roles);
        const hasRole = currentUser.roles.some((r: any) => {
            const roleName = typeof r === 'string' ? r : r.name;
            return requiredRoles.includes(roleName);
        });
        
        if (hasRole) {
            console.log('Role Guard - Access granted by multiple roles');
            return true;
        }
    }

    console.log('Role Guard - Access denied, redirecting to unauthorized');
    router.navigate(['/unauthorized']);
    return false;
};
