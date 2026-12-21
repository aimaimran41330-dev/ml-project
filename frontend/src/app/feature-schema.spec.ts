import { FEATURES } from './feature-schema';

describe('feature schema', () => {
  it('defines the 15 model inputs with unique names', () => {
    expect(FEATURES.length).toBe(15);
    expect(new Set(FEATURES.map((f) => f.name)).size).toBe(15);
  });

  it('gives every category field a list of options', () => {
    for (const field of FEATURES.filter((f) => f.kind === 'category')) {
      expect((field.options ?? []).length).toBeGreaterThan(1);
    }
  });

  it('bounds the month between 1 and 12', () => {
    const month = FEATURES.find((f) => f.name === 'purchase_month');
    expect(month?.min).toBe(1);
    expect(month?.max).toBe(12);
  });
});
