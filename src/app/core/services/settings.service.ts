import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';

@Injectable({
    providedIn: 'root',
})
export class SettingsService {
    private apiUrl = `${environment.apiUrl}/tenant`;

    constructor(private http: HttpClient) {}

    getSettings(): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/settings`);
    }

    updateSettings(data: any): Observable<any> {
        return this.http.put<any>(`${this.apiUrl}/settings`, data);
    }

    getBusinessSettings(): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/settings/business`);
    }

    updateBusinessSettings(data: any): Observable<any> {
        return this.http.put<any>(`${this.apiUrl}/settings/business`, data);
    }

    getBookingSettings(): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/settings/booking`);
    }

    updateBookingSettings(data: any): Observable<any> {
        return this.http.put<any>(`${this.apiUrl}/settings/booking`, data);
    }

    getNotificationSettings(): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/settings/notifications`);
    }

    updateNotificationSettings(data: any): Observable<any> {
        return this.http.put<any>(`${this.apiUrl}/settings/notifications`, data);
    }

    getIntegrationSettings(): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/settings/integrations`);
    }

    updateIntegrationSettings(data: any): Observable<any> {
        return this.http.put<any>(`${this.apiUrl}/settings/integrations`, data);
    }
}
