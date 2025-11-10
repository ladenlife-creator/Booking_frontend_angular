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
import { DashboardStats } from '../../core/models';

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
        private bookingService: BookingService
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

        // Load upcoming bookings
        this.bookingService.getUpcomingBookings().subscribe({
            next: (response) => {
                const bookings = response.data || response;
                this.upcomingBookings = Array.isArray(bookings) ? bookings.slice(0, 5) : [];
                this.loading = false;
            },
            error: (error) => {
                console.error('Error loading upcoming bookings:', error);
                this.upcomingBookings = [];
                this.loading = false;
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
}
