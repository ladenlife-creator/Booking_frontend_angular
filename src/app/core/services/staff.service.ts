import { Injectable } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import { Staff } from '../models';

@Injectable({
    providedIn: 'root',
})
export class StaffService {
    private apiUrl = `${environment.apiUrl}/tenant`;

    constructor(private http: HttpClient) {}

    getStaff(params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/staff`, {
            params: httpParams,
        });
    }

    getStaffMember(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/staff/${id}`);
    }

    createStaff(data: Partial<Staff>): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/staff`, data);
    }

    updateStaff(id: number, data: Partial<Staff>): Observable<any> {
        return this.http.put<any>(`${this.apiUrl}/staff/${id}`, data);
    }

    deleteStaff(id: number): Observable<any> {
        return this.http.delete<any>(`${this.apiUrl}/staff/${id}`);
    }

    getSchedule(id: number, params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/staff/${id}/schedule`, {
            params: httpParams,
        });
    }

    getDefaultWorkingHours(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/staff/${id}/default-working-hours`);
    }

    updateSchedule(id: number, data: any): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/staff/${id}/schedule`, data);
    }

    getBookings(id: number, params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/staff/${id}/bookings`, {
            params: httpParams,
        });
    }

    getAvailability(id: number, params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/staff/${id}/availability`, {
            params: httpParams,
        });
    }

    addBreak(id: number, data: any): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/staff/${id}/break`, data);
    }

    removeBreak(id: number, breakId: number): Observable<any> {
        return this.http.delete<any>(
            `${this.apiUrl}/staff/${id}/break/${breakId}`
        );
    }

    getPerformanceMetrics(id: number, params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/staff/${id}/performance`, {
            params: httpParams,
        });
    }

    getUtilizationData(id: number, params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/staff/${id}/utilization`, {
            params: httpParams,
        });
    }

    getStats(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/staff/${id}/stats`);
    }

    checkAvailability(id: number, data: { start_time: string; duration: number; service_id?: number }): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/staff/${id}/check-availability`, data);
    }
}
