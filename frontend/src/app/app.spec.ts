import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { App, isStaticHost } from './app';
import { ApiService } from './api.service';

describe('App', () => {
  beforeEach(async () => {
    sessionStorage.clear();
    await TestBed.configureTestingModule({
      imports: [App],
      providers: [provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();
  });

  it('creates the app with the 15 model inputs', () => {
    const app = TestBed.createComponent(App).componentInstance;
    expect(app).toBeTruthy();
    expect(app.fields.length).toBe(15);
  });

  it('shows the heading and student details', async () => {
    const fixture = TestBed.createComponent(App);
    await fixture.whenStable();
    const html = fixture.nativeElement as HTMLElement;
    expect(html.querySelector('h1')?.textContent).toContain('Customer Satisfaction Prediction');
    expect(html.querySelector('.student')?.textContent).toContain('232046');
  });

  it('asks the user to log in before predicting', async () => {
    const fixture = TestBed.createComponent(App);
    await fixture.whenStable();
    const html = fixture.nativeElement as HTMLElement;
    expect(html.querySelector('.auth')).not.toBeNull();
    const button = html.querySelector('main > form button[type="submit"]') as HTMLButtonElement;
    expect(button.disabled).toBe(true);
  });

  it('fills the form from a catalog order', () => {
    const app = TestBed.createComponent(App).componentInstance;
    app.useOrder({
      order_id: 'DEMO-001', price: 29.4, freight_value: 22.3, product_weight_g: 150,
      product_length_cm: 25, product_height_cm: 7, product_width_cm: 35, payment_installments: 1,
      payment_value: 51.7, delivery_days: 24, estimated_days: 28, purchase_month: 10,
      order_status: 'delivered', payment_type: 'credit_card', customer_state: 'SP',
      product_category_name: 'bebes',
    });
    expect(app.values['price']).toBe(29.4);
    expect(app.values['customer_state']).toBe('SP');
    expect(app.selectedOrder()).toBe('DEMO-001');
  });

  it('shows the form when a session already exists', async () => {
    const api = TestBed.inject(ApiService);
    api.token.set('a'.repeat(64));
    api.username.set('aima_01');
    const fixture = TestBed.createComponent(App);
    await fixture.whenStable();
    const html = fixture.nativeElement as HTMLElement;
    expect(html.querySelector('.userbar')?.textContent).toContain('aima_01');
  });
});

describe('isStaticHost', () => {
  it('detects GitHub Pages only', () => {
    expect(isStaticHost('aimaimran41330-dev.github.io')).toBe(true);
    expect(isStaticHost('localhost')).toBe(false);
    expect(isStaticHost('ec2-3-14-15-92.compute-1.amazonaws.com')).toBe(false);
  });
});
