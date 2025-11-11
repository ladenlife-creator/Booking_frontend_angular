import { Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { Router, RouterModule, ActivatedRoute } from '@angular/router';
import { forkJoin } from 'rxjs';
import { catchError } from 'rxjs/operators';
import { of } from 'rxjs';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatIconModule } from '@angular/material/icon';
import { MatButtonModule } from '@angular/material/button';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { BookingService } from '../../../core/services/booking.service';
import { CustomerService } from '../../../core/services/customer.service';
import { ServiceService } from '../../../core/services/service.service';
import { StaffService } from '../../../core/services/staff.service';
import { AuthService } from '../../../core/services/auth.service';
import { PublicTenantService } from '../../../core/services/public-tenant.service';
import { HeaderComponent } from '../../../../../../components/header/header.component';
import { LocationBarComponent } from '../../../../../../components/location-bar/location-bar.component';
import { ServiceCardComponent, ServiceCard } from '../../../../../../components/service-card/service-card.component';

@Component({
  selector: 'app-booking-create',
  standalone: true,
  imports: [
    CommonModule, 
    FormsModule,
    RouterModule,
    MatCardModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
    MatIconModule,
    MatButtonModule,
    MatCheckboxModule,
    MatProgressSpinnerModule,
    MatSnackBarModule,
    HeaderComponent,
    LocationBarComponent,
    ServiceCardComponent,
  ],
  template: `
    <div class="booking-page">
      <!-- Header Component -->
      <app-header></app-header>
      
      <!-- Location Bar -->
      <app-location-bar></app-location-bar>

      <div class="main-content">
        <!-- Loading State -->
        <div class="loading" *ngIf="loadingData">
          <div class="spinner-large"></div>
          <span>Loading data...</span>
        </div>

        <div class="content-wrapper" *ngIf="!loadingData">
          <!-- Step 1: Select Service -->
          <div class="step-section" *ngIf="!form.service_id">
            <div class="section-header">
              <h2>Selecione um Serviço</h2>
              <p>Escolha o serviço que deseja agendar</p>
            </div>
            
            <div class="services-grid" *ngIf="services.length > 0">
              <app-service-card
                *ngFor="let service of services"
                [service]="convertToServiceCard(service)"
                [selected]="form.service_id === service.id"
                (serviceClick)="onServiceCardClick($event)">
              </app-service-card>
            </div>
            
            <div class="empty-state" *ngIf="services.length === 0">
              <span class="material-icons">room_service</span>
              <p>Nenhum serviço disponível. Por favor, crie um serviço primeiro.</p>
            </div>
          </div>

          <!-- Step 2: Booking Details Form -->
          <div class="step-section" *ngIf="form.service_id">
            <div class="section-header">
              <button type="button" class="back-button" (click)="form.service_id = null">
                <span class="material-icons">arrow_back</span>
                Voltar
              </button>
              <h2>Detalhes da Reserva</h2>
              <p>Preencha os detalhes para completar a reserva</p>
            </div>

            <form (ngSubmit)="onSubmit()" class="booking-form">
              <!-- Row 1: Tenant, Customer, Service -->
              <div class="grid grid-cols-3">
                <!-- Tenant -->
                <div class="form-field">
                  <label class="form-label">Tenant*</label>
                  <div class="select-container">
                    <span class="select-prefix material-icons">domain</span>
                    <select 
                      class="select-input"
                      [(ngModel)]="form.tenant_id" 
                      name="tenant_id" 
                      required
                      [disabled]="loadingData">
                      <option value="">Select a tenant</option>
                      <option *ngFor="let tenant of tenants" [value]="tenant.id">
                        {{ getTenantDisplayName(tenant) }}
                      </option>
                    </select>
                  </div>
                  <div class="hint" *ngIf="tenants.length > 0">
                    Select a tenant ({{ tenants.length }} available)
                  </div>
                  <div class="hint error" *ngIf="tenants.length === 0">
                    No tenants found. Please create a tenant first.
                  </div>
                </div>

                <!-- Customer -->
                <div class="form-field">
                  <label class="form-label">Customer*</label>
                  <div class="select-container">
                    <span class="select-prefix material-icons">person</span>
                    <select 
                      class="select-input"
                      [(ngModel)]="form.customer_id" 
                      name="customer_id" 
                      required>
                      <option value="">Select a customer</option>
                      <option *ngFor="let customer of customers" [value]="customer.id">
                        {{ getCustomerDisplayName(customer) }}
                      </option>
                    </select>
                  </div>
                  <div class="hint" *ngIf="customers.length > 0">
                    Select a customer ({{ customers.length }} available)
                  </div>
                  <div class="hint error" *ngIf="customers.length === 0">
                    No customers found. Please create a customer first.
                  </div>
                </div>

                <!-- Service -->
                <div class="form-field">
                  <label class="form-label">Service*</label>
                  <div class="select-container">
                    <span class="select-prefix material-icons">room_service</span>
                    <select 
                      class="select-input"
                      [(ngModel)]="form.service_id" 
                      name="service_id" 
                      required
                      (change)="onServiceChange()">
                      <option value="">Select a service</option>
                      <option *ngFor="let service of services" [value]="service.id">
                        {{ service.name }}<span *ngIf="service.price"> - {{ service.price | currency:'EUR':'symbol':'1.2-2' }}</span>
                      </option>
                    </select>
                  </div>
                  <div class="hint" *ngIf="services.length > 0">
                    Select a service ({{ services.length }} available)
                  </div>
                  <div class="hint error" *ngIf="services.length === 0">
                    No services found. Please create a service first.
                  </div>
                </div>
              </div>

              <!-- Row 2: Staff, Start Time -->
              <div class="grid grid-cols-2">
                <!-- Staff -->
                <div class="form-field">
                  <label class="form-label">Staff*</label>
                  <div class="select-container">
                    <span class="select-prefix material-icons">badge</span>
                    <select 
                      class="select-input"
                      [(ngModel)]="form.staff_id" 
                      name="staff_id" 
                      required>
                      <option value="">Select staff</option>
                      <option *ngFor="let staff of staffMembers" [value]="staff.id">
                        {{ getStaffDisplayName(staff) }}
                      </option>
                    </select>
                  </div>
                  <div class="hint" *ngIf="staffMembers.length > 0">
                    Select a staff member (required)
                  </div>
                  <div class="hint error" *ngIf="staffMembers.length === 0">
                    No staff members available. Please create a staff member first.
                  </div>
                </div>

                <!-- Start Time -->
                <div class="form-field">
                  <label class="form-label">Start Time*</label>
                  <div class="input-wrapper">
                    <input 
                      type="datetime-local" 
                      class="input-field datetime-input-hidden"
                      [(ngModel)]="form.start_time" 
                      name="start_time"
                      (change)="updateDisplayTime()"
                      required
                    >
                    <input 
                      type="text" 
                      class="input-field datetime-input-display"
                      [value]="displayStartTime"
                      (click)="openDateTimePicker()"
                      (focus)="openDateTimePicker()"
                      placeholder="mm/dd/yyyy, --:-- --"
                      readonly
                      required
                    >
                    <span class="select-prefix material-icons">schedule</span>
                    <span class="input-suffix material-icons">calendar_today</span>
                  </div>
                </div>
              </div>

              <!-- Row 3: Duration & Price -->
              <div class="grid grid-cols-2">
                <!-- Duration -->
                <div class="form-field">
                  <label class="form-label">Duration (minutes)</label>
                  <div class="input-wrapper">
                    <input 
                      type="number" 
                      class="input-field"
                      [(ngModel)]="form.duration" 
                      name="duration"
                      min="15"
                      max="480"
                      value="60"
                    >
                    <span class="select-prefix material-icons">timer</span>
                  </div>
                  <div class="hint">15-480 minutes</div>
                </div>

                <!-- Price -->
                <div class="form-field">
                  <label class="form-label">Price</label>
                  <div class="input-wrapper">
                    <input 
                      type="number" 
                      class="input-field"
                      [(ngModel)]="form.price" 
                      name="price"
                      step="0.01"
                      value="0.00"
                    >
                    <span class="select-prefix material-icons">attach_money</span>
                  </div>
                </div>
              </div>

              <!-- Customer Notes -->
              <div class="form-field">
                <label class="form-label">Customer Notes</label>
                <div class="input-wrapper">
                  <textarea 
                    class="textarea-field"
                    [(ngModel)]="form.customer_notes" 
                    name="customer_notes"
                    placeholder="Add any special notes or requirements..."
                  ></textarea>
                  <span class="select-prefix material-icons">note</span>
                </div>
              </div>

              <!-- Checkboxes -->
              <div class="checkbox-group">
                <label class="checkbox-item">
                  <div class="checkbox" [class.checked]="form.send_confirmation">
                    <span class="material-icons" *ngIf="form.send_confirmation" style="color: white; font-size: 12px;">check</span>
                  </div>
                  <input 
                    type="checkbox" 
                    [(ngModel)]="form.send_confirmation" 
                    name="send_confirmation"
                    style="display: none;"
                  >
                  Send Confirmation Email
                </label>
                <label class="checkbox-item">
                  <div class="checkbox" [class.checked]="form.auto_confirm">
                    <span class="material-icons" *ngIf="form.auto_confirm" style="color: white; font-size: 12px;">check</span>
                  </div>
                  <input 
                    type="checkbox" 
                    [(ngModel)]="form.auto_confirm" 
                    name="auto_confirm"
                    style="display: none;"
                  >
                  Auto Confirm Booking
                </label>
              </div>

              <!-- Action Buttons -->
              <div class="button-group">
                <button 
                  type="button" 
                  class="button button-stroked"
                  routerLink="/bookings">
                  <span class="material-icons">cancel</span>
                  Cancel
                </button>
                <button 
                  type="submit" 
                  class="button button-filled"
                  [disabled]="loading || !form.tenant_id || !form.customer_id || !form.service_id || !form.start_time || !form.staff_id">
                  <span class="spinner" *ngIf="loading"></span>
                  <span class="material-icons" *ngIf="!loading">save</span>
                  {{ loading ? 'Saving...' : 'Save Booking' }}
                </button>
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>
  `,
  styles: [`
    :root {
      --primary-50: #f0f9ff;
      --primary-100: #e0f2fe;
      --primary-200: #bae6fd;
      --primary-300: #7dd3fc;
      --primary-400: #38bdf8;
      --primary-500: #0ea5e9;
      --primary-600: #0284c7;
      --primary-700: #0369a1;
      --primary-800: #075985;
      --primary-900: #0c4a6e;
      --secondary-50: #fdf2f8;
      --secondary-100: #fce7f3;
      --secondary-200: #fbcfe8;
      --secondary-300: #f9a8d4;
      --secondary-400: #f472b6;
      --secondary-500: #ec4899;
      --secondary-600: #db2777;
      --secondary-700: #be185d;
      --secondary-800: #9d174d;
      --secondary-900: #831843;
      --slate-50: #f8fafc;
      --slate-100: #f1f5f9;
      --slate-200: #e2e8f0;
      --slate-300: #cbd5e1;
      --slate-400: #94a3b8;
      --slate-500: #64748b;
      --slate-600: #475569;
      --slate-700: #334155;
      --slate-800: #1e293b;
      --slate-900: #0f172a;
      --gray-50: #f9fafb;
      --gray-100: #f3f4f6;
      --gray-200: #e5e7eb;
      --gray-300: #d1d5db;
      --gray-400: #9ca3af;
      --gray-500: #6b7280;
      --gray-600: #4b5563;
      --gray-700: #374151;
      --gray-800: #1f2937;
      --gray-900: #111827;
    }

    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }

    :host {
      display: block;
      font-family: 'Inter', sans-serif;
      background: #f5f5f5;
      min-height: 100vh;
      color: var(--slate-700);
    }

    .booking-page {
      display: flex;
      flex-direction: column;
      min-height: 100vh;
    }

    .main-content {
      flex: 1;
      max-width: 1200px;
      margin: 0 auto;
      width: 100%;
      padding: 24px;
    }

    .content-wrapper {
      animation: fade-in 0.5s ease-out;
    }

    .step-section {
      background: white;
      border-radius: 16px;
      padding: 32px;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
      margin-top: 24px;
    }

    .section-header {
      margin-bottom: 32px;
    }

    .section-header h2 {
      font-size: 2rem;
      font-weight: 700;
      color: var(--slate-900);
      margin-bottom: 8px;
    }

    .section-header p {
      color: var(--slate-600);
      font-size: 1rem;
    }

    .back-button {
      display: flex;
      align-items: center;
      gap: 8px;
      background: transparent;
      border: none;
      color: var(--primary-500);
      cursor: pointer;
      padding: 8px 0;
      margin-bottom: 16px;
      font-size: 14px;
      font-weight: 500;
      transition: color 0.2s ease;
    }

    .back-button:hover {
      color: var(--primary-600);
    }

    .services-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
      gap: 24px;
      margin-top: 24px;
    }

    .empty-state {
      text-align: center;
      padding: 60px 20px;
      color: var(--slate-500);
    }

    .empty-state .material-icons {
      font-size: 64px;
      margin-bottom: 16px;
      opacity: 0.5;
    }

    .booking-form {
      margin-top: 24px;
    }

    .grid {
      display: grid;
      gap: 24px;
      margin-bottom: 24px;
    }

    .grid-cols-3 {
      grid-template-columns: repeat(3, 1fr);
    }

    .grid-cols-2 {
      grid-template-columns: repeat(2, 1fr);
    }

    .grid-cols-1 {
      grid-template-columns: 1fr;
    }

    @media (max-width: 768px) {
      .grid-cols-3, .grid-cols-2 {
        grid-template-columns: 1fr;
      }
    }

    .form-field {
      width: 100%;
      position: relative;
    }

    .form-label {
      display: block;
      margin-bottom: 8px;
      font-weight: 500;
      color: var(--slate-700);
      font-size: 0.9rem;
    }

    .select-container {
      position: relative;
      border: 1px solid var(--slate-300);
      border-radius: 10px;
      padding: 12px 16px;
      background: white;
      cursor: pointer;
      transition: all 0.2s ease;
    }

    .select-container:hover {
      border-color: var(--primary-400);
      box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
    }

    .select-container:focus-within {
      border-color: var(--primary-500);
      box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2);
      outline: 2px solid transparent;
    }

    .select-prefix {
      position: absolute;
      left: 12px;
      top: 50%;
      transform: translateY(-50%);
      color: var(--slate-400);
      font-size: 18px;
    }

    .select-input {
      width: 100%;
      padding-left: 40px;
      border: none;
      background: transparent;
      font-size: 16px;
      color: var(--slate-900);
      cursor: pointer;
    }

    .select-input:focus {
      outline: none;
    }

    .input-wrapper {
      position: relative;
      width: 100%;
    }

    .input-field {
      width: 100%;
      padding: 12px 16px 12px 40px;
      border: 1px solid var(--slate-300);
      border-radius: 10px;
      font-size: 16px;
      color: var(--slate-900);
      background: white;
      transition: all 0.2s ease;
    }

    .input-field:focus {
      outline: none;
      border-color: var(--primary-500);
      box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2);
    }

    .input-field:hover {
      border-color: var(--primary-400);
    }

    .input-suffix {
      position: absolute;
      right: 12px;
      top: 50%;
      transform: translateY(-50%);
      color: var(--slate-500);
      pointer-events: none;
      font-size: 20px;
      width: 20px;
      height: 20px;
      transition: color 0.2s ease;
    }

    .input-wrapper:hover .input-suffix,
    .input-field:focus ~ .input-suffix {
      color: var(--primary-500);
    }

    .textarea-field {
      width: 100%;
      padding: 12px 16px 12px 44px;
      border: 1px solid var(--slate-300);
      border-radius: 10px;
      font-size: 16px;
      color: var(--slate-900);
      background: white;
      resize: vertical;
      min-height: 100px;
      transition: all 0.2s ease;
      font-family: inherit;
      line-height: 1.6;
    }

    .textarea-field:hover {
      border-color: var(--primary-400);
    }

    .textarea-field:focus {
      outline: none;
      border-color: var(--primary-500);
      box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2);
    }

    .textarea-field::placeholder {
      color: var(--slate-400);
      opacity: 0.7;
    }

    .input-wrapper .select-prefix {
      position: absolute;
      left: 12px;
      top: 50%;
      transform: translateY(-50%);
      color: var(--slate-500);
      pointer-events: none;
      z-index: 1;
      font-size: 18px;
      transition: color 0.2s ease;
    }

    .input-wrapper:hover .select-prefix,
    .input-field:focus ~ .select-prefix,
    .textarea-field:focus ~ .select-prefix {
      color: var(--primary-500);
    }

    .datetime-input-hidden {
      position: absolute;
      opacity: 0;
      width: 1px;
      height: 1px;
      padding: 0;
      border: none;
      pointer-events: none;
      z-index: -1;
    }

    .datetime-input-display {
      cursor: pointer;
      position: relative;
      z-index: 1;
      padding-right: 40px;
    }

    .datetime-input-display:focus {
      cursor: text;
    }

    .hint {
      margin-top: 6px;
      font-size: 0.8125rem;
      color: var(--slate-500);
      line-height: 1.4;
      font-weight: 400;
    }

    .hint.error {
      color: var(--secondary-600);
    }

    .checkbox-group {
      display: flex;
      flex-direction: column;
      gap: 16px;
      padding: 20px;
      background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
      border-radius: 12px;
      border: 1px solid var(--slate-200);
      margin: 24px 0;
      box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.05);
    }

    .checkbox-item {
      display: flex;
      align-items: center;
      cursor: pointer;
      padding: 8px;
      border-radius: 8px;
      transition: background-color 0.2s ease;
    }

    .checkbox-item:hover {
      background: rgba(59, 130, 246, 0.05);
    }

    .checkbox {
      width: 20px;
      height: 20px;
      border: 2px solid var(--slate-400);
      border-radius: 6px;
      margin-right: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      transition: all 0.2s ease;
    }

    .checkbox.checked {
      background: var(--primary-500);
      border-color: var(--primary-500);
    }

    .button-group {
      display: flex;
      gap: 16px;
      padding-top: 24px;
    }

    .button {
      flex: 1;
      padding: 14px 24px;
      border-radius: 10px;
      font-weight: 600;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      transition: all 0.2s ease;
      font-size: 15px;
      letter-spacing: 0.01em;
      border: none;
      font-family: inherit;
    }

    .button:disabled {
      opacity: 0.6;
      cursor: not-allowed;
      transform: none !important;
    }

    .button-stroked {
      background: white;
      color: var(--slate-700);
      border: 1.5px solid var(--slate-300);
      box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
    }

    .button-stroked:hover:not(:disabled) {
      background: var(--slate-50);
      border-color: var(--slate-400);
      box-shadow: 0 2px 4px 0 rgba(0, 0, 0, 0.1);
      transform: translateY(-1px);
    }

    .button-filled {
      background: linear-gradient(90deg, #3b82f6, #8b5cf6, #ec4899);
      color: white;
      box-shadow: 0 4px 6px -1px rgba(59, 130, 246, 0.3), 0 2px 4px -1px rgba(139, 92, 246, 0.2);
    }

    .button-filled:hover:not(:disabled) {
      box-shadow: 0 8px 16px -4px rgba(59, 130, 246, 0.4), 0 4px 8px -2px rgba(139, 92, 246, 0.3);
      transform: translateY(-2px);
    }

    .spinner {
      width: 16px;
      height: 16px;
      border: 2px solid transparent;
      border-top: 2px solid currentColor;
      border-radius: 50%;
      animation: spin 1s linear infinite;
    }

    @keyframes fade-in {
      from { opacity: 0; }
      to { opacity: 1; }
    }

    @keyframes slide-up {
      from {
        opacity: 0;
        transform: translateY(20px);
      }
      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    @keyframes spin {
      0% { transform: rotate(0deg); }
      100% { transform: rotate(360deg); }
    }

    .loading {
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 32px;
      color: var(--slate-600);
    }

    .spinner-large {
      width: 40px;
      height: 40px;
      margin-right: 16px;
      border: 3px solid var(--slate-200);
      border-top-color: var(--slate-400);
      border-radius: 50%;
      animation: spin 1s linear infinite;
    }

    .material-icons {
      font-family: 'Material Icons';
      font-weight: normal;
      font-style: normal;
      font-size: 20px;
      line-height: 1;
      letter-spacing: normal;
      text-transform: none;
      display: inline-block;
      white-space: nowrap;
      word-wrap: normal;
      direction: ltr;
      -webkit-font-feature-settings: 'liga';
      -webkit-font-smoothing: antialiased;
    }
  `]
})
export class BookingCreateComponent implements OnInit {
  loading = false;
  loadingData = true;
  
  tenants: any[] = [];
  customers: any[] = [];
  services: any[] = [];
  staffMembers: any[] = [];
  displayStartTime: string = '';


  form = {
    tenant_id: null as number | null,
    customer_id: null as number | null,
    staff_id: null as number | null,
    service_id: null as number | null,
    start_time: '',
    duration: 60,
    price: 0,
    customer_notes: '',
    send_confirmation: false,
    auto_confirm: false
  };

  constructor(
    private bookingService: BookingService,
    private customerService: CustomerService,
    private serviceService: ServiceService,
    private staffService: StaffService,
    private authService: AuthService,
    private publicTenantService: PublicTenantService,
    private router: Router,
    private route: ActivatedRoute,
    private snackBar: MatSnackBar
  ) {}

  ngOnInit(): void {
    this.loadFormData();
  }

  updateDisplayTime(): void {
    if (this.form.start_time) {
      const date = new Date(this.form.start_time);
      if (!isNaN(date.getTime())) {
        // Format: MM/DD/YYYY, HH:MM AM/PM
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        const year = date.getFullYear();
        
        let hours = date.getHours();
        const minutes = String(date.getMinutes()).padStart(2, '0');
        const period = hours >= 12 ? 'PM' : 'AM';
        hours = hours % 12;
        hours = hours ? hours : 12; // 0 should be 12
        const displayHours = String(hours).padStart(2, '0');
        
        this.displayStartTime = `${month}/${day}/${year}, ${displayHours}:${minutes} ${period}`;
      } else {
        this.displayStartTime = '';
      }
    } else {
      this.displayStartTime = '';
    }
  }

  openDateTimePicker(): void {
    const hiddenInput = document.querySelector('input[name="start_time"]') as HTMLInputElement;
    if (hiddenInput) {
      hiddenInput.focus();
      if (typeof (hiddenInput as any).showPicker === 'function') {
        try {
          (hiddenInput as any).showPicker();
        } catch (e) {
          hiddenInput.click();
        }
      } else {
        hiddenInput.click();
      }
    }
  }


  loadFormData(): void {
    this.loadingData = true;
    
    forkJoin({
      tenants: this.publicTenantService.getTenants().pipe(
        catchError(err => {
          console.error('❌ Error loading tenants:', err);
          this.snackBar.open(
            'Failed to load tenants. Please check your connection and try again.',
            'Close',
            {
              duration: 5000,
              panelClass: ['error-snackbar']
            }
          );
          return of({ data: [] });
        })
      ),
      customers: this.customerService.getCustomers().pipe(
        catchError(err => {
          console.warn('⚠️ Error loading customers:', err);
          return of({ data: [] });
        })
      ),
      services: this.serviceService.getServices().pipe(
        catchError(err => {
          console.warn('⚠️ Error loading services:', err);
          return of({ data: [] });
        })
      ),
      staff: this.staffService.getStaff().pipe(
        catchError(err => {
          console.warn('⚠️ Error loading staff:', err);
          return of({ data: [] });
        })
      )
    }).subscribe({
      next: (results) => {
        const tenantsData = results.tenants?.data || results.tenants;
        if (Array.isArray(tenantsData)) {
          this.tenants = tenantsData;
        } else {
          this.tenants = [];
        }
        
        if (Array.isArray(results.customers?.data)) {
          this.customers = results.customers.data;
        } else if (Array.isArray(results.customers)) {
          this.customers = results.customers;
        } else {
          this.customers = [];
        }
        
        if (Array.isArray(results.services?.data)) {
          this.services = results.services.data;
        } else if (Array.isArray(results.services)) {
          this.services = results.services;
        } else {
          this.services = [];
        }
        
        if (Array.isArray(results.staff?.data)) {
          this.staffMembers = results.staff.data;
        } else if (Array.isArray(results.staff)) {
          this.staffMembers = results.staff;
        } else {
          this.staffMembers = [];
        }
        
        if (this.tenants.length === 1 && !this.form.tenant_id) {
          this.form.tenant_id = this.tenants[0].id;
        }
        
        // Check for service_id, staff_id, and start_time in query params
        this.route.queryParams.subscribe(params => {
          if (params['service_id']) {
            const serviceId = parseInt(params['service_id']);
            if (serviceId && this.services.find(s => s.id === serviceId)) {
              this.form.service_id = serviceId;
              this.onServiceChange();
            }
          }
          
          if (params['staff_id']) {
            const staffId = parseInt(params['staff_id']);
            if (staffId && this.staffMembers.find(s => s.id === staffId)) {
              this.form.staff_id = staffId;
            }
          }

          if (params['start_time']) {
            // Parse ISO datetime string
            const dateTime = new Date(params['start_time']);
            if (!isNaN(dateTime.getTime())) {
              // Convert to local datetime-local format (YYYY-MM-DDTHH:mm)
              const year = dateTime.getFullYear();
              const month = String(dateTime.getMonth() + 1).padStart(2, '0');
              const day = String(dateTime.getDate()).padStart(2, '0');
              const hours = String(dateTime.getHours()).padStart(2, '0');
              const minutes = String(dateTime.getMinutes()).padStart(2, '0');
              this.form.start_time = `${year}-${month}-${day}T${hours}:${minutes}`;
              this.updateDisplayTime();
            }
          }
        });
        
        this.loadingData = false;
        
        // Update display time if start_time is already set
        if (this.form.start_time) {
          this.updateDisplayTime();
        }
      },
      error: (error) => {
        console.error('❌ Error loading form data:', error);
        this.loadingData = false;
        this.snackBar.open('Error loading form data. Please refresh the page.', 'Close', {
          duration: 5000,
          panelClass: ['error-snackbar']
        });
      }
    });
  }

  getTenantDisplayName(tenant: any): string {
    if (tenant.name) {
      return tenant.name;
    }
    if (tenant.domain) {
      return tenant.domain;
    }
    return `Tenant #${tenant.id}`;
  }

  getStaffDisplayName(staff: any): string {
    if (staff.user?.name) {
      return staff.user.name;
    }
    if (staff.first_name || staff.last_name) {
      return `${staff.first_name || ''} ${staff.last_name || ''}`.trim();
    }
    if (staff.title) {
      return staff.title;
    }
    return `Staff #${staff.id}`;
  }

  getCustomerDisplayName(customer: any): string {
    const name = customer.first_name && customer.last_name 
      ? `${customer.first_name} ${customer.last_name}`.trim()
      : customer.name || `Customer #${customer.id}`;
    
    if (customer.email) {
      return `${name} (${customer.email})`;
    }
    return name;
  }

  onServiceChange(): void {
    const selectedService = this.services.find(s => s.id === this.form.service_id);
    if (selectedService) {
      if (selectedService.price) {
        this.form.price = parseFloat(selectedService.price) || 0;
      }
      if (selectedService.duration) {
        this.form.duration = parseInt(selectedService.duration) || 60;
      }
    }
  }

  convertToServiceCard(service: any): ServiceCard {
    return {
      id: service.id,
      name: service.name,
      description: service.description,
      price: parseFloat(service.price) || 0,
      duration: parseInt(service.duration) || 60,
      icon: '🔧',
      rating: 4.5,
      currency: 'EUR'
    };
  }

  onServiceCardClick(serviceCard: ServiceCard): void {
    this.form.service_id = serviceCard.id;
    this.onServiceChange();
  }

  onSubmit() {
    if (!this.form.tenant_id || !this.form.customer_id || !this.form.service_id) {
      this.snackBar.open('Please fill in all required fields', 'Close', {
        duration: 4000,
        panelClass: ['error-snackbar']
      });
      return;
    }

    if (!this.form.staff_id) {
      this.snackBar.open('Please select a staff member', 'Close', {
        duration: 4000,
        panelClass: ['error-snackbar']
      });
      return;
    }


    this.loading = true;
    
    let startTime = this.form.start_time;
    if (startTime && !startTime.includes('T')) {
      startTime = new Date(startTime).toISOString();
    } else if (startTime) {
      const date = new Date(startTime);
      startTime = date.toISOString();
    }
    
    const bookingData: any = {
      tenant_id: this.form.tenant_id,
      customer_id: this.form.customer_id,
      staff_id: this.form.staff_id,
      service_id: this.form.service_id,
      start_time: startTime,
      duration: this.form.duration || 60,
      price: this.form.price || 0,
      customer_notes: this.form.customer_notes || null,
      send_confirmation: this.form.send_confirmation ? 'true' : 'false',
      auto_confirm: this.form.auto_confirm ? 'true' : 'false'
    };

    this.bookingService.createBooking(bookingData).subscribe({
      next: (response) => {
        this.loading = false;
        this.snackBar.open(
          response.message || 'Booking created successfully!', 
          'Close', 
          {
            duration: 5000,
            panelClass: ['success-snackbar']
          }
        );

        setTimeout(() => {
          this.router.navigate(['/bookings']);
        }, 1500);
      },
      error: (error) => {
        console.error('Error creating booking:', error);
        this.loading = false;
        
        let errorMessage = error.error?.message || 'Failed to create booking. Please try again.';
        
        if (error.error?.errors) {
          const errors = error.error.errors;
          const errorList = Object.keys(errors).map(key => {
            return `${key}: ${Array.isArray(errors[key]) ? errors[key].join(', ') : errors[key]}`;
          }).join('\n');
          errorMessage = `${errorMessage}\n${errorList}`;
        }
        
        this.snackBar.open(errorMessage, 'Close', {
          duration: 8000,
          panelClass: ['error-snackbar']
        });
      }
    });
  }
}