import { describe, expect, it } from 'vitest';
import { accFormFrom, accTabForError, toAccPayload } from './acc-override-form';
import type { AccOverrideForm } from './acc-override-form';

const form = (patch: Partial<AccOverrideForm>): AccOverrideForm => ({
    ...accFormFrom({
        server_name: 'FastGrid ACC',
        password: '',
        clear_password: false,
        password_set: true,
        track: 'monza',
        car_group: 'GT3',
        max_car_slots: 30,
        ambient_temp: 22,
        cloud_level: 0.1,
        rain: 0,
        weather_randomness: 1,
        pre_race_waiting_time_seconds: 80,
        session_over_time_seconds: 180,
        sessions: [],
    }),
    ...patch,
});

describe('toAccPayload', () => {
    it('sends no until while the override is indefinite', () => {
        const payload = toAccPayload(
            form({ until_enabled: false, until: '2026-12-08T19:00' }),
        );

        expect(payload.until).toBeNull();
        expect(payload).not.toHaveProperty('until_enabled');
    });

    it('sends no until when the date is still empty', () => {
        expect(
            toAccPayload(form({ until_enabled: true, until: '' })).until,
        ).toBeNull();
    });

    it('sends the chosen until', () => {
        expect(
            toAccPayload(
                form({ until_enabled: true, until: '2026-12-08T19:00' }),
            ).until,
        ).toBe('2026-12-08T19:00');
    });
});

describe('accTabForError', () => {
    it('opens the duration tab for an until error', () => {
        expect(accTabForError('until')).toBe('duration');
    });
});
