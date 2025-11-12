import { Component, OnInit, ViewChild } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterModule } from '@angular/router';
import { MatCardModule } from '@angular/material/card';
import { MatIconModule } from '@angular/material/icon';
import { MatButtonModule } from '@angular/material/button';
import { MatTableModule } from '@angular/material/table';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatChipsModule } from '@angular/material/chips';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatMenuModule } from '@angular/material/menu';
import { NgApexchartsModule, ChartComponent, ApexChart, ApexAxisChartSeries, ApexXAxis, ApexDataLabels, ApexStroke, ApexYAxis, ApexTitleSubtitle, ApexLegend, ApexPlotOptions, ApexFill, ApexTooltip } from 'ng-apexcharts';
import { DashboardService } from '../../core/services/dashboard.service';
import { BookingService } from '../../core/services/booking.service';
import { CustomerService } from '../../core/services/customer.service';
import { StaffService } from '../../core/services/staff.service';
import { DashboardStats, Booking } from '../../core/models';
import { DateTime } from 'luxon';

export type ChartOptions = {
    series: ApexAxisChartSeries | number[];
    chart: ApexChart;
    xaxis?: ApexXAxis;
    dataLabels?: ApexDataLabels;
    stroke?: ApexStroke;
    yaxis?: ApexYAxis;
    title?: ApexTitleSubtitle;
    legend?: ApexLegend;
    plotOptions?: ApexPlotOptions;
    fill?: ApexFill;
    tooltip?: ApexTooltip;
    colors?: string[];
    labels?: string[];
};

@Component({
    selector: 'app-dashboard',
    standalone: true,
    imports: [
        CommonModule,
        RouterModule,
        MatCardModule,
        MatIconModule,
        MatButtonModule,
        MatTableModule,
        MatProgressSpinnerModule,
        MatChipsModule,
        MatTooltipModule,
        MatMenuModule,
        NgApexchartsModule,
    ],
    templateUrl: './dashboard.component.html',
    styleUrls: ['./dashboard.component.scss'],
})
export class DashboardComponent implements OnInit {
    @ViewChild('revenueChart') revenueChart!: ChartComponent;
    @ViewChild('bookingsChart') bookingsChart!: ChartComponent;
    @ViewChild('servicesChart') servicesChart!: ChartComponent;

    stats: DashboardStats | null = null;
    recentBookings: any[] = [];
    upcomingBookings: any[] = [];
    upcomingBookingsCount: number = 0;
    todayBookingsCount: number = 0;
    totalBookingsCount: number = 0;
    totalRevenue: number = 0;
    totalCustomersCount: number = 0;
    totalStaffCount: number = 0;
    loading = true;

    displayedColumns: string[] = [
        'booking_number',
        'customer',
        'service',
        'date',
        'status',
    ];

    // Chart configurations
    revenueChartOptions: Partial<ChartOptions> = {};
    bookingsChartOptions: Partial<ChartOptions> = {};
    servicesChartOptions: Partial<ChartOptions> = {};

    // Mock data for charts
    topServices = [
        { name: 'Corte de Cabelo', count: 145, revenue: 4350, color: '#3b82f6' },
        { name: 'Manicure', count: 128, revenue: 3200, color: '#8b5cf6' },
        { name: 'Massagem', count: 98, revenue: 4900, color: '#10b981' },
        { name: 'Depilação', count: 87, revenue: 2610, color: '#f59e0b' },
        { name: 'Coloração', count: 65, revenue: 3900, color: '#ef4444' },
    ];

    staffPerformance = [
        { name: 'João Silva', bookings: 89, revenue: 5340, rating: 4.8 },
        { name: 'Maria Santos', bookings: 76, revenue: 4560, rating: 4.9 },
        { name: 'Pedro Costa', bookings: 71, revenue: 4260, rating: 4.7 },
        { name: 'Ana Oliveira', bookings: 68, revenue: 4080, rating: 4.6 },
    ];

    constructor(
        private dashboardService: DashboardService,
        private bookingService: BookingService,
        private customerService: CustomerService,
        private staffService: StaffService
    ) {}

    ngOnInit(): void {
        this.loadDashboardData();
        this.initializeCharts();
    }

    loadDashboardData(): void {
        this.loading = true;

        // Load stats
        this.dashboardService.getTenantStats().subscribe({
            next: (response) => {
                this.stats = response.data || response;
            },
            error: (error) => {
                console.error('Error loading stats:', error);
                // Mock data for demonstration
                this.stats = {
                    total_bookings: 523,
                    total_revenue: 15690,
                    total_customers: 342,
                    total_staff: 12,
                    bookings_today: 18,
                    bookings_upcoming: 45,
                    revenue_today: 540,
                    bookings_this_month: 156,
                    revenue_this_month: 4680,
                };
            },
        });

        // Load recent bookings
        this.bookingService.getBookings({ limit: 5, sort: '-created_at' }).subscribe({
            next: (response) => {
                const bookings = response.data || response;
                this.recentBookings = Array.isArray(bookings) ? bookings : [];
            },
            error: (error) => {
                console.error('Error loading recent bookings:', error);
                this.recentBookings = [];
            },
        });

        // Load today's bookings - using same method as schedule
        const now = DateTime.now();
        const todayStart = now.startOf('day');
        const todayEnd = now.endOf('day');
        
        this.bookingService.getBookings({
            start_date: todayStart.toISODate(),
            end_date: todayEnd.toISODate(),
            sort: 'start_time'
        }).subscribe({
            next: (response) => {
                const bookings = response.data || response || [];
                // Count all bookings for today
                this.todayBookingsCount = Array.isArray(bookings) ? bookings.length : 0;
            },
            error: (error) => {
                console.error('Error loading today bookings:', error);
                this.todayBookingsCount = 0;
            },
        });

        // Load upcoming bookings - buscar todas as próximas reservas (próximos 30 dias)
        const endDate = now.plus({ days: 30 }); // Próximos 30 dias para ter mais reservas
        
        this.bookingService.getBookings({
            start_date: now.toISODate(),
            end_date: endDate.toISODate(),
            sort: 'start_time',
            limit: 100 // Buscar mais reservas
        }).subscribe({
            next: (response) => {
                const bookings = response.data || response || [];
                // Filter only upcoming bookings (start_time > now) and sort by start_time
                const allUpcoming = (Array.isArray(bookings) ? bookings : [])
                    .filter((booking: Booking) => {
                        if (!booking.start_time) return false;
                        const startTime = DateTime.fromISO(booking.start_time);
                        // Apenas reservas futuras (não canceladas ou concluídas)
                        const statusSlug = this.getStatusSlug(booking.status);
                        const isActive = statusSlug !== 'cancelled' && statusSlug !== 'completed';
                        return startTime > now && isActive;
                    })
                    .sort((a: Booking, b: Booking) => {
                        const timeA = DateTime.fromISO(a.start_time || '');
                        const timeB = DateTime.fromISO(b.start_time || '');
                        return timeA.toMillis() - timeB.toMillis();
                    });
                
                // Store total count
                this.upcomingBookingsCount = allUpcoming.length;
                
                // Show up to 15 upcoming bookings for the list (aumentado de 10 para 15)
                this.upcomingBookings = allUpcoming.slice(0, 15);
                this.loading = false;
            },
            error: (error) => {
                console.error('Error loading upcoming bookings:', error);
                this.upcomingBookings = [];
                this.upcomingBookingsCount = 0;
                this.loading = false;
            },
        });

        // Load total bookings count
        this.bookingService.getBookings({}).subscribe({
            next: (response) => {
                const bookings = response.data || response || [];
                this.totalBookingsCount = Array.isArray(bookings) ? bookings.length : 0;
                
                // Calculate total revenue from completed bookings
                const completedBookings = (Array.isArray(bookings) ? bookings : [])
                    .filter((booking: Booking) => {
                        const statusSlug = this.getStatusSlug(booking.status);
                        return statusSlug === 'completed';
                    });
                
                this.totalRevenue = completedBookings.reduce((sum: number, booking: Booking) => {
                    return sum + (booking.price || 0);
                }, 0);
            },
            error: (error) => {
                console.error('Error loading total bookings:', error);
                this.totalBookingsCount = 0;
                this.totalRevenue = 0;
            },
        });

        // Load total customers count
        this.customerService.getCustomers({}).subscribe({
            next: (response) => {
                const customers = response.data || response || [];
                this.totalCustomersCount = Array.isArray(customers) ? customers.length : 0;
            },
            error: (error) => {
                console.error('Error loading customers:', error);
                this.totalCustomersCount = 0;
            },
        });

        // Load total staff count
        this.staffService.getStaff({}).subscribe({
            next: (response) => {
                const staff = response.data || response || [];
                // Filter only active staff
                const activeStaff = (Array.isArray(staff) ? staff : [])
                    .filter((member: any) => member.is_active !== false);
                this.totalStaffCount = activeStaff.length;
            },
            error: (error) => {
                console.error('Error loading staff:', error);
                this.totalStaffCount = 0;
            },
        });
    }

    initializeCharts(): void {
        // Revenue Chart
        this.revenueChartOptions = {
            series: [{
                name: 'Receita',
                data: [2800, 3200, 2900, 3400, 3100, 3600, 3300, 3800, 3500, 4100, 3900, 4200]
            }],
            chart: {
                type: 'area',
                height: 300,
                toolbar: { show: false },
                fontFamily: 'inherit',
            },
            colors: ['#3b82f6'],
            dataLabels: { enabled: false },
            stroke: { curve: 'smooth', width: 3 },
            fill: {
                type: 'gradient',
                gradient: {
                    shadeIntensity: 1,
                    opacityFrom: 0.7,
                    opacityTo: 0.2,
                }
            },
            xaxis: {
                categories: ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'],
            },
            yaxis: {
                labels: {
                    formatter: (value) => `€${value}`
                }
            },
            tooltip: {
                y: {
                    formatter: (value) => `€${value}`
                }
            }
        };

        // Bookings Status Chart
        this.bookingsChartOptions = {
            series: [145, 89, 234, 45, 10],
            chart: {
                type: 'donut',
                height: 300,
                fontFamily: 'inherit',
            },
            labels: ['Confirmado', 'Pendente', 'Concluído', 'Cancelado', 'Não Compareceu'],
            colors: ['#10b981', '#f59e0b', '#3b82f6', '#ef4444', '#6b7280'],
            legend: {
                position: 'bottom',
            },
            plotOptions: {
                pie: {
                    donut: {
                        size: '70%',
                        labels: {
                            show: true,
                            total: {
                                show: true,
                                label: 'Total',
                                formatter: () => '523'
                            }
                        }
                    }
                }
            },
            dataLabels: {
                enabled: true,
                formatter: (val: number) => `${val.toFixed(0)}%`
            }
        };

        // Top Services Chart
        this.servicesChartOptions = {
            series: [{
                name: 'Reservas',
                data: [145, 128, 98, 87, 65]
            }],
            chart: {
                type: 'bar',
                height: 300,
                toolbar: { show: false },
                fontFamily: 'inherit',
            },
            colors: ['#8b5cf6'],
            plotOptions: {
                bar: {
                    borderRadius: 8,
                    horizontal: true,
                    distributed: false,
                }
            },
            dataLabels: { enabled: false },
            xaxis: {
                categories: ['Corte de Cabelo', 'Manicure', 'Massagem', 'Depilação', 'Coloração'],
            }
        };
    }

    getStatusColor(status: string): string {
        const colors: { [key: string]: string } = {
            pending: 'bg-yellow-100 text-yellow-800',
            confirmed: 'bg-blue-100 text-blue-800',
            completed: 'bg-green-100 text-green-800',
            cancelled: 'bg-red-100 text-red-800',
            no_show: 'bg-orange-100 text-orange-800',
        };
        return colors[status] || 'bg-gray-100 text-gray-800';
    }

    getStatusIcon(status: string): string {
        const icons: { [key: string]: string } = {
            pending: 'schedule',
            confirmed: 'check_circle',
            completed: 'task_alt',
            cancelled: 'cancel',
            no_show: 'person_off',
        };
        return icons[status] || 'help';
    }

    getTrendIcon(value: number): string {
        return value >= 0 ? 'trending_up' : 'trending_down';
    }

    getTrendColor(value: number): string {
        return value >= 0 ? 'text-green-600' : 'text-red-600';
    }

    // Helper methods for upcoming bookings display
    getBookingTime(booking: Booking): string {
        if (!booking.start_time) return '';
        const startTime = DateTime.fromISO(booking.start_time);
        const endTime = booking.end_time ? DateTime.fromISO(booking.end_time) : startTime.plus({ hours: 1 });
        return `${startTime.toFormat('HH:mm')} - ${endTime.toFormat('HH:mm')}`;
    }

    getBookingDate(booking: Booking): string {
        if (!booking.start_time) return '';
        const startTime = DateTime.fromISO(booking.start_time);
        const now = DateTime.now();
        
        if (startTime.hasSame(now, 'day')) {
            return 'Hoje';
        } else if (startTime.hasSame(now.plus({ days: 1 }), 'day')) {
            return 'Amanhã';
        } else {
            return startTime.toFormat('dd MMM yyyy');
        }
    }

    getCustomerName(booking: Booking): string {
        if (booking.customer) {
            return `${booking.customer.first_name || ''} ${booking.customer.last_name || ''}`.trim() || 'Cliente desconhecido';
        }
        return 'Cliente desconhecido';
    }

    getStaffName(booking: Booking): string {
        if (booking.staff) {
            if (booking.staff.user?.name) {
                return booking.staff.user.name;
            }
            return `${booking.staff.first_name || ''} ${booking.staff.last_name || ''}`.trim() || 'Funcionário desconhecido';
        }
        return 'Funcionário desconhecido';
    }

    getStatusColorHex(status: any): string {
        const statusSlug = this.getStatusSlug(status);
        const colors: Record<string, string> = {
            confirmed: '#10b981', // green
            pending: '#f59e0b', // yellow
            completed: '#6b7280', // gray
            cancelled: '#ef4444', // red
            no_show: '#9ca3af', // gray
        };
        return colors[statusSlug] || '#9ca3af';
    }

    getStatusSlug(status: any): string {
        if (!status) return 'pending';
        if (typeof status === 'string') return status;
        return (status as any).slug || (status as any).name?.toLowerCase() || 'pending';
    }

    getStatusLabel(status: any): string {
        const statusSlug = this.getStatusSlug(status);
        const labels: Record<string, string> = {
            confirmed: 'Confirmado',
            pending: 'Pendente',
            completed: 'Concluído',
            cancelled: 'Cancelado',
            no_show: 'Não Compareceu',
        };
        return labels[statusSlug] || statusSlug;
    }
}
