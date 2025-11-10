import { Injectable } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';

@Injectable({
    providedIn: 'root',
})
export class PublicTenantService {
    private apiUrl = `${environment.apiUrl}/public`;

    constructor(private http: HttpClient) {}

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

    getTenantLocations(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/tenants/${id}/locations`);
    }

    getTenantServices(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/tenants/${id}/services`);
    }

    getTenantStaff(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/tenants/${id}/staff`);
    }

    getTenantAvailability(id: number, params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/tenants/${id}/availability`, {
            params: httpParams,
        });
    }
}
