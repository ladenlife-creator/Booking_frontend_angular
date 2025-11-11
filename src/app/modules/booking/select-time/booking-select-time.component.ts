import { Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { Router, RouterModule, ActivatedRoute } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatCardModule } from '@angular/material/card';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { HeaderComponent } from '../../../../../../components/header/header.component';
import { LocationBarComponent } from '../../../../../../components/location-bar/location-bar.component';

@Component({
  selector: 'app-booking-select-time',
  standalone: true,
  imports: [
    CommonModule,
    FormsModule,
    RouterModule,
    MatButtonModule,
    MatIconModule,
    MatCardModule,
    MatProgressSpinnerModule,
    MatSnackBarModule,
    HeaderComponent,
    LocationBarComponent,
  ],
  template: `
    <div class="select-time-page">
      <!-- Header Component -->
      <app-header></app-header>
      
      <!-- Location Bar -->
      <app-location-bar></app-location-bar>

      <div class="main-content">
        <div class="time-picker-container">
          <div class="section-header">
            <button type="button" class="back-button" (click)="goBack()">
              <span class="material-icons">arrow_back</span>
              Voltar
            </button>
            <h2>Selecione o Horário</h2>
            <p *ngIf="serviceName && staffName">
              Para o serviço: <strong>{{ serviceName }}</strong> com <strong>{{ staffName }}</strong>
            </p>
            <p *ngIf="!serviceName || !staffName">Escolha o horário desejado</p>
          </div>

          <div class="current-time">
            Hora atual: <span id="currentTime">{{ currentTime }}</span>
          </div>

          <div class="date-selector">
            <label class="date-label">Data:</label>
            <input 
              type="date" 
              class="date-input"
              [(ngModel)]="selectedDate"
              [min]="minDate"
              (change)="onDateChange()"
              name="bookingDate"
            >
          </div>

          <div class="time-display" *ngIf="selectedTime">
            {{ selectedTime }}
          </div>
          <div class="time-display placeholder" *ngIf="!selectedTime">
            --:-- --
          </div>

          <div class="time-grid">
            <div 
              class="time-option"
              *ngFor="let time of timeSlots"
              [class.selected]="selectedTimeSlot === time.value"
              (click)="selectTime(time)">
              {{ time.display }}
            </div>
          </div>

          <div class="controls">
            <button class="btn-cancel" (click)="clearSelection()">
              Limpar
            </button>
            <button 
              class="btn-confirm" 
              (click)="confirmTime()"
              [disabled]="!selectedTime || !selectedDate">
              Confirmar Horário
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
      background: linear-gradient(135deg, #f0f9ff, #e0f2fe);
      min-height: 100vh;
      color: #334155;
    }

    .select-time-page {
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
      display: flex;
      justify-content: center;
      align-items: flex-start;
    }

    .time-picker-container {
      background: white;
      border-radius: 16px;
      box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
      width: 100%;
      max-width: 600px;
      padding: 30px;
      text-align: center;
    }

    .section-header {
      margin-bottom: 25px;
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

    h2 {
      color: #0c4a6e;
      margin-bottom: 10px;
      font-size: 1.8rem;
    }

    .section-header p {
      color: #64748b;
      font-size: 0.95rem;
      margin: 0;
    }

    .current-time {
      font-size: 1.1rem;
      font-weight: 600;
      color: #0369a1;
      margin-bottom: 20px;
    }

    .date-selector {
      margin: 20px 0;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 12px;
    }

    .date-label {
      font-weight: 600;
      color: #475569;
    }

    .date-input {
      padding: 10px 16px;
      border: 2px solid #e2e8f0;
      border-radius: 8px;
      font-size: 16px;
      color: #334155;
      cursor: pointer;
      transition: all 0.3s ease;
    }

    .date-input:hover {
      border-color: #7dd3fc;
    }

    .date-input:focus {
      outline: none;
      border-color: #0ea5e9;
      box-shadow: 0 0 0 3px rgba(14, 165, 233, 0.1);
    }

    .time-display {
      font-size: 2rem;
      font-weight: 700;
      color: #0ea5e9;
      margin: 20px 0;
      background: #f0f9ff;
      padding: 15px;
      border-radius: 10px;
      display: inline-block;
      min-width: 200px;
    }

    .time-display.placeholder {
      color: #94a3b8;
    }

    .time-grid {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 12px;
      margin: 20px 0;
      max-height: 400px;
      overflow-y: auto;
      padding: 10px;
    }

    .time-option {
      background: #f1f5f9;
      border: 2px solid #e2e8f0;
      border-radius: 8px;
      padding: 12px;
      cursor: pointer;
      transition: all 0.3s ease;
      font-weight: 500;
      color: #475569;
      user-select: none;
    }

    .time-option:hover {
      background: #e0f2fe;
      border-color: #7dd3fc;
      transform: translateY(-2px);
    }

    .time-option.selected {
      background: #0ea5e9;
      color: white;
      border-color: #0284c7;
      box-shadow: 0 4px 12px rgba(14, 165, 233, 0.3);
    }

    .controls {
      display: flex;
      justify-content: center;
      gap: 15px;
      margin-top: 25px;
    }

    .btn-confirm,
    .btn-cancel {
      padding: 12px 25px;
      border: none;
      border-radius: 8px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.3s ease;
      font-size: 15px;
    }

    .btn-confirm {
      background: linear-gradient(90deg, #0ea5e9, #0284c7);
      color: white;
    }

    .btn-confirm:hover:not(:disabled) {
      background: linear-gradient(90deg, #0284c7, #0369a1);
      transform: translateY(-2px);
      box-shadow: 0 4px 12px rgba(2, 132, 199, 0.3);
    }

    .btn-confirm:disabled {
      opacity: 0.5;
      cursor: not-allowed;
    }

    .btn-cancel {
      background: #f1f5f9;
      color: #475569;
    }

    .btn-cancel:hover {
      background: #e2e8f0;
    }

    @media (max-width: 768px) {
      .time-grid {
        grid-template-columns: repeat(3, 1fr);
      }

      .time-picker-container {
        padding: 20px;
      }
    }

    @media (max-width: 480px) {
      .time-grid {
        grid-template-columns: repeat(2, 1fr);
      }
    }
  `]
})
export class BookingSelectTimeComponent implements OnInit {
  currentTime: string = '';
  selectedTime: string = '';
  selectedTimeSlot: string = '';
  selectedDate: string = '';
  minDate: string = '';
  timeSlots: Array<{ display: string; value: string }> = [];
  serviceId: number | null = null;
  staffId: number | null = null;
  serviceName: string = '';
  staffName: string = '';

  constructor(
    private router: Router,
    private route: ActivatedRoute,
    private snackBar: MatSnackBar
  ) {}

  ngOnInit(): void {
    this.updateCurrentTime();
    setInterval(() => this.updateCurrentTime(), 1000);

    // Set minimum date to today
    const today = new Date();
    this.minDate = today.toISOString().split('T')[0];
    this.selectedDate = this.minDate;

    // Get service_id and staff_id from query params
    this.route.queryParams.subscribe(params => {
      if (params['service_id']) {
        this.serviceId = parseInt(params['service_id']);
      }
      if (params['staff_id']) {
        this.staffId = parseInt(params['staff_id']);
      }
      if (params['service_name']) {
        this.serviceName = params['service_name'];
      }
      if (params['staff_name']) {
        this.staffName = params['staff_name'];
      }

      if (!this.serviceId || !this.staffId) {
        this.snackBar.open('Serviço ou funcionário não especificado', 'Fechar', {
          duration: 3000
        });
        this.router.navigate(['/services']);
      }
    });

    this.generateTimeSlots();
  }

  updateCurrentTime(): void {
    const now = new Date();
    this.currentTime = now.toLocaleTimeString('pt-PT', {
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
      hour12: false
    });
  }

  generateTimeSlots(): void {
    this.timeSlots = [];
    
    // Generate time slots in 30-minute intervals from 8:00 to 20:00
    for (let hour = 8; hour < 20; hour++) {
      for (let minute = 0; minute < 60; minute += 30) {
        const time24 = `${hour.toString().padStart(2, '0')}:${minute.toString().padStart(2, '0')}`;
        
        // Convert to 12-hour format
        let displayHour = hour % 12;
        if (displayHour === 0) displayHour = 12;
        
        const period = hour >= 12 ? 'PM' : 'AM';
        const timeString = `${displayHour}:${minute.toString().padStart(2, '0')} ${period}`;
        
        this.timeSlots.push({
          display: timeString,
          value: time24
        });
      }
    }
  }

  selectTime(time: { display: string; value: string }): void {
    this.selectedTimeSlot = time.value;
    this.selectedTime = time.display;
  }

  clearSelection(): void {
    this.selectedTime = '';
    this.selectedTimeSlot = '';
  }

  onDateChange(): void {
    // Reset time selection when date changes
    this.clearSelection();
  }

  confirmTime(): void {
    if (!this.selectedTime || !this.selectedDate) {
      this.snackBar.open('Por favor, selecione uma data e horário', 'Fechar', {
        duration: 3000
      });
      return;
    }

    if (!this.serviceId || !this.staffId) {
      this.snackBar.open('Serviço ou funcionário não especificado', 'Fechar', {
        duration: 3000
      });
      return;
    }

    // Combine date and time
    const dateTime = `${this.selectedDate}T${this.selectedTimeSlot}:00`;
    const isoDateTime = new Date(dateTime).toISOString();

    // Navigate to create booking with all parameters
    this.router.navigate(['/bookings/create'], {
      queryParams: {
        service_id: this.serviceId,
        staff_id: this.staffId,
        start_time: isoDateTime
      }
    });
  }

  goBack(): void {
    if (this.serviceId) {
      this.router.navigate(['/bookings/select-staff'], {
        queryParams: { service_id: this.serviceId }
      });
    } else {
      this.router.navigate(['/services']);
    }
  }
}

