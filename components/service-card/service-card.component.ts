import { Component, Input, Output, EventEmitter } from '@angular/core';
import { CommonModule } from '@angular/common';

export interface ServiceCard {
  id: number;
  name: string;
  description?: string;
  price: number;
  duration?: number;
  icon?: string;
  rating?: number;
  currency?: string;
  image?: string;
}

@Component({
  selector: 'app-service-card',
  standalone: true,
  imports: [CommonModule],
  templateUrl: './service-card.component.html',
  styleUrls: ['./service-card.component.css']
})
export class ServiceCardComponent {
  @Input() service!: ServiceCard;
  @Input() selected: boolean = false;
  @Output() serviceClick = new EventEmitter<ServiceCard>();

  onServiceClick() {
    this.serviceClick.emit(this.service);
  }

  onBookClick(event: Event) {
    event.stopPropagation();
    this.serviceClick.emit(this.service);
  }

  getStars(): string[] {
    const rating = this.service.rating || 0;
    const fullStars = Math.floor(rating);
    const stars = [];
    
    for (let i = 0; i < fullStars; i++) {
      stars.push('★');
    }
    
    if (rating % 1 !== 0) {
      stars.push('☆');
    }
    
    return stars;
  }

  getCurrency(): string {
    return this.service.currency || 'EUR';
  }
}

