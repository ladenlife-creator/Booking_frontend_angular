import { Injectable } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import { Schedule } from '../models';

@Injectable({
    providedIn: 'root',
})
export class ScheduleService {
    private apiUrl = `${environment.apiUrl}/tenant`;

    constructor(private http: HttpClient) {}

    getSchedules(params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/schedules`, {
            params: httpParams,
        });
    }

    getSchedule(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/schedules/${id}`);
    }

    createSchedule(data: Partial<Schedule>): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/schedules`, data);
    }

    updateSchedule(id: number, data: Partial<Schedule>): Observable<any> {
        return this.http.put<any>(`${this.apiUrl}/schedules/${id}`, data);
    }

    deleteSchedule(id: number): Observable<any> {
        return this.http.delete<any>(`${this.apiUrl}/schedules/${id}`);
    }

    getEntitySchedule(type: string, id: number): Observable<any> {
        return this.http.get<any>(
            `${this.apiUrl}/schedules/entity/${type}/${id}`
        );
    }

    updateEntitySchedule(type: string, id: number, data: any): Observable<any> {
        return this.http.post<any>(
            `${this.apiUrl}/schedules/entity/${type}/${id}`,
            data
        );
    }

    bulkCreate(data: any): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/schedules/bulk-create`, data);
    }

    bulkDelete(data: any): Observable<any> {
        return this.http.request<any>(
            'delete',
            `${this.apiUrl}/schedules/bulk-delete`,
            { body: data }
        );
    }
}
