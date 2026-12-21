import { TestBed } from '@angular/core/testing';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ApiService, authInterceptor } from './api.service';

describe('ApiService', () => {
  let api: ApiService;
  let http: HttpTestingController;

  beforeEach(() => {
    sessionStorage.clear();
    TestBed.configureTestingModule({
      providers: [provideHttpClient(withInterceptors([authInterceptor])), provideHttpClientTesting()],
    });
    api = TestBed.inject(ApiService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('stores the token after login and sends it on later calls', () => {
    api.login('aima_01', 'secret-pass').subscribe();
    const login = http.expectOne('/api/auth/login');
    expect(login.request.method).toBe('POST');
    expect(login.request.headers.has('Authorization')).toBe(false);
    login.flush({ token: 'f'.repeat(64), token_type: 'Bearer', expires_at: 'x', username: 'aima_01' });
    expect(api.loggedIn()).toBe(true);
    expect(api.username()).toBe('aima_01');

    api.orders(2, 8).subscribe();
    const orders = http.expectOne('/api/orders?page=2&per_page=8');
    expect(orders.request.headers.get('Authorization')).toBe('Bearer ' + 'f'.repeat(64));
    orders.flush({ items: [], total: 0, page: 2, per_page: 8, dataset: 'demo_orders.csv' });
  });

  it('posts predictions to /api/predict', () => {
    api.predict({ price: 10 }).subscribe();
    const req = http.expectOne('/api/predict');
    expect(req.request.method).toBe('POST');
    expect(req.request.body).toEqual({ price: 10 });
    req.flush({ id: 1, label: 'happy' });
  });

  it('clears the session on logout', () => {
    api.token.set('a'.repeat(64));
    api.logout().subscribe();
    http.expectOne('/api/auth/logout').flush(null, { status: 204, statusText: 'No Content' });
    expect(api.loggedIn()).toBe(false);
    expect(api.username()).toBeNull();
  });
});
