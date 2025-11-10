import { Injectable } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import { Location } from '../models';

@Injectable({
    providedIn: 'root',
})
export class LocationService {
    private apiUrl = `${environment.apiUrl}/tenant`;

    constructor(private http: HttpClient) {}

    getLocations(params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/locations`, {
            params: httpParams,
        });
    }

    getLocation(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/locations/${id}`);
    }

    createLocation(data: Partial<Location>): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/locations`, data);
    }

    updateLocation(id: number, data: Partial<Location>): Observable<any> {
        return this.http.put<any>(`${this.apiUrl}/locations/${id}`, data);
    }

    deleteLocation(id: number): Observable<any> {
        return this.http.delete<any>(`${this.apiUrl}/locations/${id}`);
    }

    getLocationStaff(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/locations/${id}/staff`);
    }

    getLocationServices(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/locations/${id}/services`);
    }

    getLocationAvailability(id: number, params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/locations/${id}/availability`, {
            params: httpParams,
        });
    }

    getLocationStats(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/locations/${id}/stats`);
    }
}
