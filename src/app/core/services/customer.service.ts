import { Injectable } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import { Customer, CustomerAddress } from '../models';

@Injectable({
    providedIn: 'root',
})
export class CustomerService {
    private apiUrl = `${environment.apiUrl}/tenant`;

    constructor(private http: HttpClient) {}

    getCustomers(params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/customers`, {
            params: httpParams,
        });
    }

    getCustomer(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/customers/${id}`);
    }

    createCustomer(data: Partial<Customer>): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/customers`, data);
    }

    updateCustomer(id: number, data: Partial<Customer>): Observable<any> {
        return this.http.put<any>(`${this.apiUrl}/customers/${id}`, data);
    }

    deleteCustomer(id: number): Observable<any> {
        return this.http.delete<any>(`${this.apiUrl}/customers/${id}`);
    }

    getCustomerBookings(id: number, params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/customers/${id}/bookings`, {
            params: httpParams,
        });
    }

    getCustomerHistory(id: number, params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/customers/${id}/history`, {
            params: httpParams,
        });
    }

    getCustomerStats(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/customers/${id}/stats`);
    }

    getTopCustomers(params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/customers/top-customers`, {
            params: httpParams,
        });
    }

    // Customer Address methods
    getAddresses(params?: any): Observable<any> {
        let httpParams = new HttpParams();
        if (params) {
            Object.keys(params).forEach((key) => {
                if (params[key] !== null && params[key] !== undefined) {
                    httpParams = httpParams.set(key, params[key]);
                }
            });
        }
        return this.http.get<any>(`${this.apiUrl}/customer-addresses`, {
            params: httpParams,
        });
    }

    getAddress(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/customer-addresses/${id}`);
    }

    createAddress(data: Partial<CustomerAddress>): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/customer-addresses`, data);
    }

    updateAddress(id: number, data: Partial<CustomerAddress>): Observable<any> {
        return this.http.put<any>(
            `${this.apiUrl}/customer-addresses/${id}`,
            data
        );
    }

    deleteAddress(id: number): Observable<any> {
        return this.http.delete<any>(`${this.apiUrl}/customer-addresses/${id}`);
    }

    getCustomerAddresses(customerId: number): Observable<any> {
        return this.http.get<any>(
            `${this.apiUrl}/customers/${customerId}/addresses`
        );
    }

    setDefaultAddress(id: number): Observable<any> {
        return this.http.post<any>(
            `${this.apiUrl}/customer-addresses/${id}/set-default`,
            {}
        );
    }

    bulkUpdateAddresses(data: any): Observable<any> {
        return this.http.post<any>(
            `${this.apiUrl}/customer-addresses/bulk-update`,
            data
        );
    }

    getAddressTypes(): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/customer-addresses/types`);
    }
}
