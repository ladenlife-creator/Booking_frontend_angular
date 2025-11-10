import { Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { AuthService } from '../../../core/services/auth.service';

@Component({
    selector: 'app-debug',
    standalone: true,
    imports: [CommonModule],
    template: `
        <div class="p-6">
            <h2 class="text-2xl font-bold mb-4">Debug - User Info</h2>
            
            <div class="bg-gray-100 p-4 rounded-lg mb-4">
                <h3 class="text-lg font-semibold mb-2">Current User:</h3>
                <pre class="text-sm">{{ userInfo | json }}</pre>
            </div>
            
            <div class="bg-gray-100 p-4 rounded-lg mb-4">
                <h3 class="text-lg font-semibold mb-2">Token:</h3>
                <p class="text-sm">{{ token ? 'Present' : 'Not found' }}</p>
            </div>
            
            <div class="bg-gray-100 p-4 rounded-lg mb-4">
                <h3 class="text-lg font-semibold mb-2">Tenant:</h3>
                <pre class="text-sm">{{ tenantInfo | json }}</pre>
            </div>
        </div>
    `,
})
export class DebugComponent implements OnInit {
    userInfo: any = null;
    token: string | null = null;
    tenantInfo: any = null;

    constructor(private authService: AuthService) {}

    ngOnInit(): void {
        this.userInfo = this.authService.getCurrentUser();
        this.token = this.authService.getToken();
        this.tenantInfo = this.authService.getCurrentTenant();
    }
}
