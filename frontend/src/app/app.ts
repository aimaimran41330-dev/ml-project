import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { HttpErrorResponse } from '@angular/common/http';
import { FEATURES } from './feature-schema';
import { ApiService, HistoryItem, Order, PredictionResponse } from './api.service';

/** GitHub Pages can only host static files, so the API-backed features are disabled there. */
export function isStaticHost(hostname: string): boolean {
  return hostname.endsWith('github.io');
}

function describeError(err: unknown): string {
  if (err instanceof HttpErrorResponse) {
    const body = err.error as { error?: string; fields?: Record<string, string> } | null;
    const fields = body?.fields ? ' (' + Object.entries(body.fields).map(([k, v]) => `${k} ${v}`).join('; ') + ')' : '';
    return `API error ${err.status || ''}: ${body?.error ?? err.message}${fields}`;
  }
  return 'Unexpected error';
}

@Component({
  selector: 'app-root',
  imports: [FormsModule],
  templateUrl: './app.html',
  styleUrl: './app.css',
})
export class App {
  readonly fields = FEATURES;
  readonly api = inject(ApiService);
  readonly deployedStatic = isStaticHost(window.location.hostname);
  readonly abs = Math.abs;
  readonly perPage = 8;

  values: Record<string, string | number | null> = {};
  authMode = signal<'login' | 'register'>('login');
  username = '';
  password = '';
  authMessage = signal('');
  loading = signal(false);
  error = signal('');
  result = signal<PredictionResponse | null>(null);
  maxAbs = signal(1);
  selectedOrder = signal<string | null>(null);
  orders = signal<Order[]>([]);
  ordersTotal = signal(0);
  ordersPage = signal(1);
  dataset = signal('');
  history = signal<HistoryItem[]>([]);

  constructor() {
    for (const field of this.fields) {
      this.values[field.name] = null;
    }
    if (!this.deployedStatic && this.api.loggedIn()) {
      this.refreshData();
    }
  }

  setMode(mode: 'login' | 'register'): void {
    this.authMode.set(mode);
    this.authMessage.set('');
  }

  submitAuth(): void {
    this.authMessage.set('');
    if (this.authMode() === 'register') {
      this.api.register(this.username, this.password).subscribe({
        next: () => {
          this.authMessage.set('Account created. You can log in now.');
          this.authMode.set('login');
        },
        error: (err: unknown) => this.authMessage.set(describeError(err)),
      });
      return;
    }
    this.api.login(this.username, this.password).subscribe({
      next: () => {
        this.password = '';
        this.refreshData();
      },
      error: (err: unknown) => this.authMessage.set(describeError(err)),
    });
  }

  logout(): void {
    const finish = () => {
      this.api.clearSession();
      this.orders.set([]);
      this.history.set([]);
      this.result.set(null);
    };
    this.api.logout().subscribe({ next: finish, error: finish });
  }

  refreshData(): void {
    this.loadOrders(1);
    this.loadHistory();
  }

  loadOrders(page: number): void {
    this.api.orders(page, this.perPage).subscribe({
      next: (data) => {
        this.orders.set(data.items);
        this.ordersTotal.set(data.total);
        this.ordersPage.set(data.page);
        this.dataset.set(data.dataset);
      },
      error: (err: unknown) => this.handleApiError(err),
    });
  }

  lastPage(): number {
    return Math.max(1, Math.ceil(this.ordersTotal() / this.perPage));
  }

  loadHistory(): void {
    this.api.history().subscribe({
      next: (data) => this.history.set(data.items),
      error: (err: unknown) => this.handleApiError(err),
    });
  }

  useOrder(order: Order): void {
    const record = order as unknown as Record<string, string | number>;
    for (const field of this.fields) {
      this.values[field.name] = record[field.name];
    }
    this.selectedOrder.set(order.order_id);
    this.result.set(null);
    this.error.set('');
  }

  submit(): void {
    this.error.set('');
    this.result.set(null);
    if (this.deployedStatic) {
      this.error.set('Static GitHub Pages demo: run the Docker stack to get predictions.');
      return;
    }
    if (!this.api.loggedIn()) {
      this.error.set('Please log in first.');
      return;
    }
    const payload = this.buildPayload();
    if (payload === null) {
      return;
    }
    const orderId = this.selectedOrder();
    if (orderId !== null) {
      payload['order_id'] = orderId;
    }
    this.loading.set(true);
    this.api.predict(payload).subscribe({
      next: (result) => {
        this.result.set(result);
        const sizes = (result.explanations ?? []).map((e) => Math.abs(e.contribution));
        this.maxAbs.set(sizes.length ? Math.max(...sizes) || 1 : 1);
        this.loading.set(false);
        this.loadHistory();
      },
      error: (err: unknown) => {
        this.loading.set(false);
        this.handleApiError(err);
      },
    });
  }

  private buildPayload(): Record<string, string | number> | null {
    const payload: Record<string, string | number> = {};
    for (const field of this.fields) {
      const value = this.values[field.name];
      if (value === null || value === '') {
        this.error.set(`Enter a value for ${field.label}`);
        return null;
      }
      if (field.kind === 'number') {
        const numeric = Number(value);
        if (!Number.isFinite(numeric)) {
          this.error.set(`Invalid number for ${field.label}`);
          return null;
        }
        if ((field.min !== undefined && numeric < field.min) || (field.max !== undefined && numeric > field.max)) {
          this.error.set(`Out-of-range value for ${field.label}`);
          return null;
        }
        payload[field.name] = numeric;
      } else {
        payload[field.name] = String(value);
      }
    }
    return payload;
  }

  private handleApiError(err: unknown): void {
    if (err instanceof HttpErrorResponse && err.status === 401) {
      this.api.clearSession();
      this.error.set('Your session expired. Please log in again.');
      return;
    }
    this.error.set(describeError(err));
  }
}
