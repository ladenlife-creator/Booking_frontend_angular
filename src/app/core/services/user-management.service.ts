import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';

@Injectable({
    providedIn: 'root'
})
export class UserManagementService {
    private apiUrl = environment.apiUrl;

    constructor(private http: HttpClient) {}

    // Get all users
    getUsers(params?: any): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/users`, { params });
    }

    // Get user by ID
    getUser(id: number): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/users/${id}`);
    }

    // Create new user
    createUser(userData: any): Observable<any> {
        return this.http.post<any>(`${this.apiUrl}/users`, userData);
    }

    // Update user
    updateUser(id: number, userData: any): Observable<any> {
        return this.http.put<any>(`${this.apiUrl}/users/${id}`, userData);
    }

    // Delete user
    deleteUser(id: number): Observable<any> {
        return this.http.delete<any>(`${this.apiUrl}/users/${id}`);
    }

    // Get roles
    getRoles(): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/roles`);
    }

    // Get tenants
    getTenants(): Observable<any> {
        return this.http.get<any>(`${this.apiUrl}/tenants`);
    }
}