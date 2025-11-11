import { Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { Router, RouterModule, ActivatedRoute } from '@angular/router';
import { MatCardModule } from '@angular/material/card';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { StaffService } from '../../../core/services/staff.service';
import { ServiceService } from '../../../core/services/service.service';
import { HeaderComponent } from '../../../../../../components/header/header.component';
import { LocationBarComponent } from '../../../../../../components/location-bar/location-bar.component';
import { Staff } from '../../../core/models';

@Component({
  selector: 'app-booking-select-staff',
  standalone: true,
  imports: [
    CommonModule,
    RouterModule,
    MatCardModule,
    MatButtonModule,
    MatIconModule,
    MatProgressSpinnerModule,
    MatSnackBarModule,
    HeaderComponent,
    LocationBarComponent,
  ],
  template: `
    <div class="select-staff-page">
      <!-- Header Component -->
      <app-header></app-header>
      
      <!-- Location Bar -->
      <app-location-bar></app-location-bar>

      <div class="main-content">
        <!-- Loading State -->
        <div class="loading" *ngIf="loading">
          <div class="spinner-large"></div>
          <span>Carregando funcionários...</span>
        </div>

        <div class="content-wrapper" *ngIf="!loading">
          <!-- Section Header -->
          <div class="section-header">
            <button type="button" class="back-button" (click)="goBack()">
              <span class="material-icons">arrow_back</span>
              Voltar
            </button>
            <div class="header-content">
              <h2>Selecione um Funcionário</h2>
              <p *ngIf="serviceName">Para o serviço: <strong>{{ serviceName }}</strong></p>
              <p *ngIf="!serviceName">Escolha o funcionário que deseja agendar</p>
            </div>
          </div>

          <!-- Staff Grid -->
          <div class="staff-grid" *ngIf="staffMembers.length > 0">
            <div 
              class="staff-card" 
              *ngFor="let staff of staffMembers"
              (click)="selectStaff(staff)">
              <div class="staff-avatar">
                <span class="avatar-text">{{ getInitials(staff) }}</span>
              </div>
              <div class="staff-content">
                <h3 class="staff-name">{{ getStaffName(staff) }}</h3>
                <p class="staff-title">{{ staff.title || 'Funcionário' }}</p>
                <p class="staff-bio" *ngIf="staff.bio">{{ staff.bio }}</p>
                <div class="staff-specialties" *ngIf="staff.specialties && staff.specialties.length > 0">
                  <span 
                    class="specialty-tag" 
                    *ngFor="let specialty of staff.specialties.slice(0, 3)">
                    {{ specialty }}
                  </span>
                </div>
                <div class="staff-rates">
                  <span class="rate" *ngIf="staff.hourly_rate">
                    <span class="material-icons">attach_money</span>
                    {{ staff.hourly_rate | number:'1.2-2' }} MZN/hr
                  </span>
                  <span class="commission" *ngIf="staff.commission_rate">
                    Comissão: {{ staff.commission_rate }}%
                  </span>
                </div>
              </div>
              <button class="select-button" (click)="selectStaff(staff); $event.stopPropagation()">
                Selecionar
              </button>
            </div>
          </div>

          <!-- Empty State -->
          <div class="empty-state" *ngIf="!loading && staffMembers.length === 0">
            <span class="material-icons">person_off</span>
            <p>Nenhum funcionário disponível para este serviço.</p>
            <button 
              mat-flat-button 
              color="primary"
              (click)="goBack()"
              class="back-button-action">
              <span class="material-icons">arrow_back</span>
              Voltar aos Serviços
            </button>
          </div>
        </div>
      </div>
    </div>
  `,
  styles: [`
    :host {
      display: block;
      font-family: 'Inter', sans-serif;
      background: #f5f5f5;
      min-height: 100vh;
      color: #334155;
    }

    .select-staff-page {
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

    .section-header {
      margin-bottom: 32px;
    }

    .back-button {
      display: flex;
      align-items: center;
      gap: 8px;
      background: transparent;
      border: none;
      color: #0ea5e9;
      cursor: pointer;
      padding: 8px 0;
      margin-bottom: 16px;
      font-size: 14px;
      font-weight: 500;
      transition: color 0.2s ease;
    }

    .back-button:hover {
      color: #0284c7;
    }

    .header-content h2 {
      font-size: 2rem;
      font-weight: 700;
      color: #0f172a;
      margin-bottom: 8px;
    }

    .header-content p {
      color: #475569;
      font-size: 1rem;
    }

    .staff-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
      gap: 24px;
      margin-top: 24px;
    }

    .staff-card {
      background: white;
      border-radius: 16px;
      padding: 24px;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
      transition: all 0.3s ease;
      cursor: pointer;
      display: flex;
      flex-direction: column;
      gap: 16px;
      border: 2px solid transparent;
    }

    .staff-card:hover {
      transform: translateY(-4px);
      box-shadow: 0 8px 24px rgba(0, 0, 0, 0.15);
      border-color: #0ea5e9;
    }

    .staff-avatar {
      width: 80px;
      height: 80px;
      border-radius: 50%;
      background: linear-gradient(135deg, #0ea5e9 0%, #8b5cf6 100%);
      display: flex;
      align-items: center;
      justify-content: center;
      margin: 0 auto;
    }

    .avatar-text {
      color: white;
      font-size: 28px;
      font-weight: 700;
    }

    .staff-content {
      text-align: center;
      flex: 1;
    }

    .staff-name {
      font-size: 20px;
      font-weight: 700;
      color: #0f172a;
      margin: 0 0 4px 0;
    }

    .staff-title {
      font-size: 16px;
      color: #64748b;
      margin: 0 0 12px 0;
      font-weight: 500;
    }

    .staff-bio {
      font-size: 14px;
      color: #475569;
      margin: 0 0 16px 0;
      line-height: 1.5;
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }

    .staff-specialties {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      justify-content: center;
      margin-bottom: 16px;
    }

    .specialty-tag {
      background: #e0f2fe;
      color: #0369a1;
      padding: 4px 12px;
      border-radius: 12px;
      font-size: 12px;
      font-weight: 500;
    }

    .staff-rates {
      display: flex;
      flex-direction: column;
      gap: 8px;
      align-items: center;
      margin-bottom: 16px;
    }

    .rate {
      display: flex;
      align-items: center;
      gap: 4px;
      color: #0ea5e9;
      font-weight: 600;
      font-size: 16px;
    }

    .rate .material-icons {
      font-size: 18px;
    }

    .commission {
      font-size: 12px;
      color: #64748b;
    }

    .select-button {
      width: 100%;
      padding: 12px 20px;
      background: linear-gradient(135deg, #FFA500 0%, #FF8C00 100%);
      color: white;
      border: none;
      border-radius: 8px;
      font-size: 15px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.3s ease;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      box-shadow: 0 2px 8px rgba(255, 165, 0, 0.3);
    }

    .select-button:hover {
      background: linear-gradient(135deg, #FF8C00 0%, #FF7F00 100%);
      transform: translateY(-2px);
      box-shadow: 0 4px 12px rgba(255, 165, 0, 0.4);
    }

    .loading {
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 60px 20px;
      color: #64748b;
    }

    .spinner-large {
      width: 40px;
      height: 40px;
      margin-right: 16px;
      border: 3px solid #e2e8f0;
      border-top-color: #94a3b8;
      border-radius: 50%;
      animation: spin 1s linear infinite;
    }

    .empty-state {
      text-align: center;
      padding: 60px 20px;
      color: #64748b;
    }

    .empty-state .material-icons {
      font-size: 64px;
      margin-bottom: 16px;
      opacity: 0.5;
    }

    .empty-state p {
      font-size: 1.1rem;
      margin-bottom: 24px;
    }

    .back-button-action {
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }

    @keyframes fade-in {
      from {
        opacity: 0;
      }
      to {
        opacity: 1;
      }
    }

    @keyframes spin {
      0% {
        transform: rotate(0deg);
      }
      100% {
        transform: rotate(360deg);
      }
    }

    @media (max-width: 768px) {
      .staff-grid {
        grid-template-columns: 1fr;
      }
    }
  `]
})
export class BookingSelectStaffComponent implements OnInit {
  loading = false;
  staffMembers: any[] = [];
  serviceId: number | null = null;
  serviceName: string = '';

  constructor(
    private staffService: StaffService,
    private serviceService: ServiceService,
    private router: Router,
    private route: ActivatedRoute,
    private snackBar: MatSnackBar
  ) {}

  ngOnInit(): void {
    this.route.queryParams.subscribe(params => {
      if (params['service_id']) {
        this.serviceId = parseInt(params['service_id']);
        this.loadServiceAndStaff();
      } else {
        this.snackBar.open('Serviço não especificado', 'Fechar', {
          duration: 3000
        });
        this.router.navigate(['/services']);
      }
    });
  }

  loadServiceAndStaff(): void {
    if (!this.serviceId) return;

    this.loading = true;

    // Carregar informações do serviço
    this.serviceService.getService(this.serviceId).subscribe({
      next: (serviceResponse) => {
        const service = serviceResponse.data || serviceResponse;
        this.serviceName = service.name || '';
      },
      error: (error) => {
        console.error('Error loading service:', error);
      }
    });

    // Carregar funcionários disponíveis para o serviço
    this.staffService.getStaff({ service_id: this.serviceId }).subscribe({
      next: (response) => {
        const staffData = response.data || response;
        this.staffMembers = Array.isArray(staffData) ? staffData : [];
        
        // Se não houver funcionários filtrados, carregar todos os ativos
        if (this.staffMembers.length === 0) {
          this.staffService.getStaff({ active_only: true }).subscribe({
            next: (allStaffResponse) => {
              const allStaffData = allStaffResponse.data || allStaffResponse;
              this.staffMembers = Array.isArray(allStaffData) ? allStaffData : [];
              this.loading = false;
            },
            error: (error) => {
              console.error('Error loading staff:', error);
              this.loading = false;
            }
          });
        } else {
          this.loading = false;
        }
      },
      error: (error) => {
        console.error('Error loading staff:', error);
        // Tentar carregar todos os funcionários ativos
        this.staffService.getStaff({ active_only: true }).subscribe({
          next: (allStaffResponse) => {
            const allStaffData = allStaffResponse.data || allStaffResponse;
            this.staffMembers = Array.isArray(allStaffData) ? allStaffData : [];
            this.loading = false;
          },
          error: (err) => {
            console.error('Error loading all staff:', err);
            this.loading = false;
          }
        });
      }
    });
  }

  getInitials(staff: any): string {
    const name = this.getStaffName(staff);
    const parts = name.split(' ');
    if (parts.length >= 2) {
      return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
    }
    return name.substring(0, 2).toUpperCase();
  }

  getStaffName(staff: any): string {
    if (staff.user?.name) {
      return staff.user.name;
    }
    if (staff.first_name && staff.last_name) {
      return `${staff.first_name} ${staff.last_name}`;
    }
    if (staff.first_name) {
      return staff.first_name;
    }
    if (staff.title) {
      return staff.title;
    }
    return `Funcionário #${staff.id}`;
  }

  selectStaff(staff: any): void {
    if (this.serviceId) {
      this.router.navigate(['/bookings/select-time'], {
        queryParams: {
          service_id: this.serviceId,
          staff_id: staff.id,
          service_name: this.serviceName,
          staff_name: this.getStaffName(staff)
        }
      });
    } else {
      this.router.navigate(['/bookings/select-time'], {
        queryParams: {
          staff_id: staff.id,
          staff_name: this.getStaffName(staff)
        }
      });
    }
  }

  goBack(): void {
    this.router.navigate(['/services']);
  }
}

