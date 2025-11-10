import { Injectable } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';

@Injectable({
    providedIn: 'root',
})
export class DashboardService {
    private apiUrl = environment.apiUrl;

    constructor(private http: HttpClient) {}

    // Global Dashboard
    getContext(): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/dashboard/context`);
    }

    getNotifications(): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/dashboard/notifications`);
    }

    subscribe(data: any): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/dashboard/subscribe`, data);
    }

    // Tenant Dashboard
    getTenantDashboard(): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/tenant/dashboard/`);
    }

    getTenantStats(params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/tenant/dashboard/stats`, {
            params: httpParams,
        });
    }

    // Staff Dashboard
    getStaffDashboard(): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/tenant/dashboard/staff`);
    }

    getStaffSchedule(params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(
            `${this.apiUrl}/tenant/dashboard/staff/schedule`,
            { params: httpParams }
        );
    }

    getStaffPerformance(params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(
            `${this.apiUrl}/tenant/dashboard/staff/performance`,
            { params: httpParams }
        );
    }
}
