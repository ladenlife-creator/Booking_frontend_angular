import { Injectable } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import { Service, ServiceCategory } from '../models';

@Injectable({
    providedIn: 'root',
})
export class ServiceService {
    private apiUrl = `${environment.apiUrl}/tenant`;

    constructor(private http: HttpClient) {}

    // Services
    getServices(params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/services`, {
            params: httpParams,
        });
    }

    getService(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/services/${id}`);
    }

    createService(data: Partial<Service>): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/services`, data);
    }

    updateService(id: number, data: Partial<Service>): Observable<any> {
        return this.http.put<any>(`${this.apiUrl}/services/${id}`, data);
    }

    deleteService(id: number): Observable<any> {
        return this.http.delete<any>(`${this.apiUrl}/services/${id}`);
    }

    getServiceStaff(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/services/${id}/staff`);
    }

    getServiceAvailability(id: number, params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/services/${id}/availability`, {
            params: httpParams,
        });
    }

    getServiceStats(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/services/${id}/stats`);
    }

    // Service Categories
    getCategories(params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/service-categories`, {
            params: httpParams,
        });
    }

    getCategory(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/service-categories/${id}`);
    }

    createCategory(data: Partial<ServiceCategory>): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/service-categories`, data);
    }

    updateCategory(id: number, data: Partial<ServiceCategory>): Observable<any> {
        return this.http.put<any>(
            `${this.apiUrl}/service-categories/${id}`,
            data
        );
    }

    deleteCategory(id: number): Observable<any> {
        return this.http.delete<any>(`${this.apiUrl}/service-categories/${id}`);
    }

    bulkUpdateCategories(data: any): Observable<any> {
        return this.http.post<any>(
            `${this.apiUrl}/service-categories/bulk-update`,
            data
        );
    }

    duplicateCategory(id: number): Observable<any> {
        return this.http.post<any>(
            `${this.apiUrl}/service-categories/${id}/duplicate`,
            {}
        );
    }
}
