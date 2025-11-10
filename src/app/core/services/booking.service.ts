import { Injectable } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import { Booking, AvailableSlot } from '../models';

@Injectable({
    providedIn: 'root',
})
export class BookingService {
    private apiUrl = `${environment.apiUrl}/tenant`;

    constructor(private http: HttpClient) {}

    getBookings(params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/bookings`, {
            params: httpParams,
        });
    }

    getBooking(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/bookings/${id}`);
    }

    createBooking(data: Partial<Booking>): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/bookings`, data);
    }

    updateBooking(id: number, data: Partial<Booking>): Observable<any> {
        return this.http.put<any>(`${this.apiUrl}/bookings/${id}`, data);
    }

    deleteBooking(id: number): Observable<any> {
        return this.http.delete<any>(`${this.apiUrl}/bookings/${id}`);
    }

    confirmBooking(id: number): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/bookings/${id}/confirm`, {});
    }

    cancelBooking(id: number, reason?: string): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/bookings/${id}/cancel`, {
            reason,
        });
    }

    rescheduleBooking(id: number, data: any): Observable<any> {
        return this.http.post<any>(
            `${this.apiUrl}/bookings/${id}/reschedule`,
            data
        );
    }

    completeBooking(id: number): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/bookings/${id}/complete`, {});
    }

    markNoShow(id: number): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/bookings/${id}/no-show`, {});
    }

    addPayment(id: number, data: any): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/bookings/${id}/payment`, data);
    }

    getAvailableSlots(params: any): Observable<AvailableSlot[]> {
        let httpParams = new HttpParams();
        Object.keys(params).forEach((key) => {
            if (params[key] !== null && params[key] !== undefined) {
                httpParams = httpParams.set(key, params[key]);
            }
        });
        return this.http.get<AvailableSlot[]>(`${this.apiUrl}/available-slots`, {
            params: httpParams,
        });
    }

    getTodayBookings(): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/bookings-today`);
    }

    getUpcomingBookings(): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/bookings-upcoming`);
    }

    getCalendarData(params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/bookings-calendar`, {
            params: httpParams,
        });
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
        return this.http.get<any>(`${this.apiUrl}/bookings-stats`, {
            params: httpParams,
        });
    }

    getByCustomer(customerId: number, params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(
            `${this.apiUrl}/customers/${customerId}/bookings`,
            { params: httpParams }
        );
    }

    getByStaff(staffId: number, params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/staff/${staffId}/bookings`, {
            params: httpParams,
        });
    }

    getStatuses(): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/booking-statuses`);
    }

    // Public booking methods
    getPublicAvailableSlots(params: any): Observable<AvailableSlot[]> {
        let httpParams = new HttpParams();
        Object.keys(params).forEach((key) => {
            if (params[key] !== null && params[key] !== undefined) {
                httpParams = httpParams.set(key, params[key]);
            }
        });
        return this.http.get<AvailableSlot[]>(
            `${environment.apiUrl}/public/bookings/available-slots`,
            { params: httpParams }
        );
    }

    createPublicBooking(data: any): Observable<any> {
        return this.http.post<any>(
            `${environment.apiUrl}/public/bookings`,
            data
        );
    }

    getPublicBooking(bookingNumber: string): Observable<any> {
        return this.http.get<any>(
            `${environment.apiUrl}/public/bookings/${bookingNumber}`
        );
    }

    cancelPublicBooking(bookingNumber: string, reason?: string): Observable<any> {
        return this.http.post<any>(
            `${environment.apiUrl}/public/bookings/${bookingNumber}/cancel`,
            { reason }
        );
    }
}
