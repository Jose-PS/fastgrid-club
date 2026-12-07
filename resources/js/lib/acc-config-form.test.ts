import { describe, expect, it } from 'vitest';
import { firstMissingAccField } from './acc-config-form';

describe('firstMissingAccField', () => {
    it('reports the circuit before the category', () => {
        expect(firstMissingAccField({ track_id: '', category: '' })).toBe(
            'track_id',
        );
    });

    it('reports the category when the circuit is set', () => {
        expect(firstMissingAccField({ track_id: 3, category: '' })).toBe(
            'category',
        );
    });

    it('accepts a circuit and a category', () => {
        expect(firstMissingAccField({ track_id: 3, category: 'GT3' })).toBe(
            null,
        );
    });
});
