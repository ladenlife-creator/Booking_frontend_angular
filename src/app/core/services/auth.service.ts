import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { BehaviorSubject, Observable, tap } from 'rxjs';
import { Router } from '@angular/router';
import { environment } from '../../../environments/environment';
import { User, Tenant } from '../models';

@Injectable({
    providedIn: 'root',
})
export class AuthService {
    private apiUrl = environment.apiUrl;
    private currentUserSubject = new BehaviorSubject<User | null>(null);
    private currentTenantSubject = new BehaviorSubject<Tenant | null>(null);

    public currentUser$ = this.currentUserSubject.asObservable();
    public currentTenant$ = this.currentTenantSubject.asObservable();

    constructor(
        private http: HttpClient,
        private router: Router
    ) {
        this.loadStoredUser();
        this.loadStoredTenant();
    }

    private loadStoredUser(): void {
        const userStr = localStorage.getItem(environment.userKey);
        if (userStr) {
            try {
                const user = JSON.parse(userStr);
                this.currentUserSubject.next(user);
            } catch (e) {
                console.error('Error parsing stored user', e);
            }
        }
    }

    private loadStoredTenant(): void {
        const tenantStr = localStorage.getItem(environment.tenantKey);
        if (tenantStr) {
            try {
                const tenant = JSON.parse(tenantStr);
                this.currentTenantSubject.next(tenant);
            } catch (e) {
                console.error('Error parsing stored tenant', e);
            }
        }
    }

    getToken(): string | null {
        return localStorage.getItem(environment.tokenKey);
    }

    getCurrentUser(): User | null {
        return this.currentUserSubject.value;
    }

    getCurrentTenant(): Tenant | null {
        return this.currentTenantSubject.value;
    }

    isAuthenticated(): boolean {
        return !!this.getToken();
    }

    login(email: string, password: string): Observable<any> {
        return this.http
            .post<any>(`${this.apiUrl}/auth/sign-in`, { 
                identifier: email, 
                password: password,
                tenant_id: null 
            })
            .pipe(
                tap((response) => {
                    if (response.data && response.data.access_token) {
                        localStorage.setItem(
                            environment.tokenKey,
                            response.data.access_token
                        );
                        if (response.data.user) {
                            localStorage.setItem(
                                environment.userKey,
                                JSON.stringify(response.data.user)
                            );
                            this.currentUserSubject.next(response.data.user);
                        }
                    }
                })
            );
    }

    register(userData: any): Observable<any> {
        return this.http
            .post<any>(`${this.apiUrl}/auth/create-user`, userData)
            .pipe(
                tap((response) => {
                    if (response.access_token) {
                        localStorage.setItem(
                            environment.tokenKey,
                            response.access_token
                        );
                        if (response.user) {
                            localStorage.setItem(
                                environment.userKey,
                                JSON.stringify(response.user)
                            );
                            this.currentUserSubject.next(response.user);
                        }
                    }
                })
            );
    }

    logout(): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/auth/logout`, {}).pipe(
            tap(() => {
                this.clearAuth();
            })
        );
    }

    private clearAuth(): void {
        localStorage.removeItem(environment.tokenKey);
        localStorage.removeItem(environment.userKey);
        localStorage.removeItem(environment.tenantKey);
        this.currentUserSubject.next(null);
        this.currentTenantSubject.next(null);
    }

    refreshToken(): Observable<any> {
        return this.http
            .post<any>(`${this.apiUrl}/auth/refresh`, {})
            .pipe(
                tap((response) => {
                    if (response.access_token) {
                        localStorage.setItem(
                            environment.tokenKey,
                            response.access_token
                        );
                    }
                })
            );
    }

    getMe(): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/auth/me`, {}).pipe(
            tap((response) => {
                if (response.user || response.data) {
                    const user = response.user || response.data;
                    localStorage.setItem(
                        environment.userKey,
                        JSON.stringify(user)
                    );
                    this.currentUserSubject.next(user);
                }
            })
        );
    }

    validateToken(): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/auth/validate-token`, {});
    }

    forgotPassword(email: string): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/auth/forgot-password`, {
            email,
        });
    }

    resetPassword(data: any): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/auth/reset-password`, data);
    }

    verifyEmail(token: string): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/auth/verify-email`, {
            token,
        });
    }

    resendVerification(email: string): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/auth/resend-verification`, {
            email,
        });
    }

    getTenants(): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/auth/tenants`);
    }

    switchTenant(tenantId: number): Observable<any> {
        return this.http
            .post<any>(`${this.apiUrl}/auth/switch-tenant`, {
                tenant_id: tenantId,
            })
            .pipe(
                tap((response) => {
                    if (response.tenant) {
                        localStorage.setItem(
                            environment.tenantKey,
                            JSON.stringify(response.tenant)
                        );
                        this.currentTenantSubject.next(response.tenant);
                    }
                })
            );
    }

    updateProfile(data: any): Observable<any> {
        return this.http.put<any>(`${this.apiUrl}/auth/me`, data).pipe(
            tap((response) => {
                if (response.user || response.data) {
                    const user = response.user || response.data;
                    localStorage.setItem(
                        environment.userKey,
                        JSON.stringify(user)
                    );
                    this.currentUserSubject.next(user);
                }
            })
        );
    }

    changePassword(data: any): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/auth/change-password`, data);
    }
}
