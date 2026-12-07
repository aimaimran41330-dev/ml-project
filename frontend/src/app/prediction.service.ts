import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';

export interface Explanation {
  feature: string;
  label: string;
  contribution: number;
  direction: 'happy' | 'unhappy';
}

export interface PredictionResponse {
  prediction: string | number;
  task: string;
  probabilities?: number[];
  disclaimer?: string;
  explanations?: Explanation[];   // NOVELTY: per-feature SHAP contributions
}

@Injectable({ providedIn: 'root' })
export class PredictionService {
  private http = inject(HttpClient);
  predict(payload: Record<string, string | number>): Observable<PredictionResponse> {
    return this.http.post<PredictionResponse>('/api/predict', payload);
  }
}
