import { Injectable, inject, signal } from '@angular/core';
import { HttpClient, HttpInterceptorFn } from '@angular/common/http';
import { Observable, tap } from 'rxjs';

export interface Explanation {
  feature: string;
  label: string;
  contribution: number;
  direction: 'happy' | 'unhappy';
}

export interface PredictionResponse {
  id: number;
  order_id: string | null;
  label: 'happy' | 'unhappy';
  prediction: string | number;
  happy_probability: number | null;
  probabilities?: number[] | null;
  explanations?: Explanation[];
  disclaimer?: string;
  served_by?: string;
  created_at: string;
}

export interface HistoryItem {
  id: number;
  order_id: string | null;
  label: 'happy' | 'unhappy';
  happy_probability: number | null;
  created_at: string;
}

export interface Order {
  order_id: string;
  price: number;
  freight_value: number;
  product_weight_g: number;
  product_length_cm: number;
  product_height_cm: number;
  product_width_cm: number;
  payment_installments: number;
  payment_value: number;
  delivery_days: number;
  estimated_days: number;
  purchase_month: number;
  order_status: string;
  payment_type: string;
  customer_state: string;
  product_category_name: string;
  happy?: number;
}

export interface OrderPage {
  items: Order[];
  total: number;
  page: number;
  per_page: number;
  dataset: string;
}

export interface Session {
  token: string;
  token_type: string;
  expires_at: string;
  username: string;
}

export interface HealthResponse {
  status: string;
  service: string;
  dataset: string;
}

const TOKEN_KEY = 'research_api_token';
const USER_KEY = 'research_api_user';

function readStored(key: string): string | null {
  try {
    return sessionStorage.getItem(key);
  } catch {
    return null;
  }
}

function writeStored(key: string, value: string | null): void {
  try {
    if (value === null) {
      sessionStorage.removeItem(key);
    } else {
      sessionStorage.setItem(key, value);
    }
  } catch {
    // storage can be unavailable (private mode); the session then lasts until reload
  }
}

/** Talks to the PHP API through /api (nginx in Docker, the dev-server proxy locally). */
@Injectable({ providedIn: 'root' })
export class ApiService {
  private readonly http = inject(HttpClient);
  readonly token = signal<string | null>(readStored(TOKEN_KEY));
  readonly username = signal<string | null>(readStored(USER_KEY));

  loggedIn(): boolean {
    return this.token() !== null;
  }

  health(): Observable<HealthResponse> {
    return this.http.get<HealthResponse>('/api/health');
  }

  register(username: string, password: string): Observable<{ id: number; username: string }> {
    return this.http.post<{ id: number; username: string }>('/api/auth/register', { username, password });
  }

  login(username: string, password: string): Observable<Session> {
    return this.http.post<Session>('/api/auth/login', { username, password }).pipe(
      tap((session) => {
        this.token.set(session.token);
        this.username.set(session.username);
        writeStored(TOKEN_KEY, session.token);
        writeStored(USER_KEY, session.username);
      }),
    );
  }

  logout(): Observable<void> {
    return this.http.post<void>('/api/auth/logout', {}).pipe(tap(() => this.clearSession()));
  }

  clearSession(): void {
    this.token.set(null);
    this.username.set(null);
    writeStored(TOKEN_KEY, null);
    writeStored(USER_KEY, null);
  }

  orders(page: number, perPage: number): Observable<OrderPage> {
    return this.http.get<OrderPage>(`/api/orders?page=${page}&per_page=${perPage}`);
  }

  predict(payload: Record<string, string | number>): Observable<PredictionResponse> {
    return this.http.post<PredictionResponse>('/api/predict', payload);
  }

  history(): Observable<{ items: HistoryItem[] }> {
    return this.http.get<{ items: HistoryItem[] }>('/api/predictions');
  }
}

/** Adds "Authorization: Bearer <token>" to API calls once the user has logged in. */
export const authInterceptor: HttpInterceptorFn = (request, next) => {
  const token = inject(ApiService).token();
  if (token !== null && request.url.startsWith('/api/')) {
    return next(request.clone({ setHeaders: { Authorization: `Bearer ${token}` } }));
  }
  return next(request);
};
