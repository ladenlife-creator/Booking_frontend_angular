import { Injectable } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';

@Injectable({
    providedIn: 'root',
})
export class AdminService {
    private apiUrl = `${environment.apiUrl}/admin`;

    constructor(private http: HttpClient) {}

    // Dashboard
    getDashboard(): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/dashboard`);
    }

    getStats(params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/dashboard/stats`, {
            params: httpParams,
        });
    }

    // Tenants
    getTenants(params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/tenants`, {
            params: httpParams,
        });
    }

    getTenant(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/tenants/${id}`);
    }

    createTenant(data: any): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/tenants`, data);
    }

    updateTenant(id: number, data: any): Observable<any> {
        return this.http.put<any>(`${this.apiUrl}/tenants/${id}`, data);
    }

    deleteTenant(id: number): Observable<any> {
        return this.http.delete<any>(`${this.apiUrl}/tenants/${id}`);
    }

    // Users
    getUsers(params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/users`, {
            params: httpParams,
        });
    }

    getUser(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/users/${id}`);
    }

    createUser(data: any): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/users`, data);
    }

    updateUser(id: number, data: any): Observable<any> {
        return this.http.put<any>(`${this.apiUrl}/users/${id}`, data);
    }

    deleteUser(id: number): Observable<any> {
        return this.http.delete<any>(`${this.apiUrl}/users/${id}`);
    }

    // Settings
    getSettings(): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/settings`);
    }
}
