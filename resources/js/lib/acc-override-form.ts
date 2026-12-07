export type AccSessionType = 'P' | 'Q' | 'R';

export type AccSessionForm = {
    hour_of_day: string;
    day_of_weekend: string;
    time_multiplier: string;
    session_type: AccSessionType;
    session_duration_minutes: string;
};

export type AccOverrideForm = {
    server_name: string;
    password: string;
    clear_password: boolean;
    track: string;
    car_group: string;
    max_car_slots: string;
    ambient_temp: string;
    cloud_level: string;
    rain: string;
    weather_randomness: string;
    pre_race_waiting_time_seconds: string;
    session_over_time_seconds: string;
    sessions: AccSessionForm[];
    until_enabled: boolean;
    until: string;
};

export type AccOverridePayload = Omit<
    AccOverrideForm,
    'until_enabled' | 'until'
> & {
    until: string | null;
};

export type AccFormSource = {
    server_name: string;
    password: string;
    clear_password: boolean;
    password_set: boolean;
    track: string;
    car_group: string;
    max_car_slots: number;
    ambient_temp: number;
    cloud_level: number;
    rain: number;
    weather_randomness: number;
    pre_race_waiting_time_seconds: number;
    session_over_time_seconds: number;
    sessions: {
        hour_of_day: number;
        day_of_weekend: number;
        time_multiplier: number;
        session_type: AccSessionType;
        session_duration_minutes: number;
    }[];
};

export type AccTabId = 'server' | 'weather' | 'sessions' | 'duration';

export const accTabIds: AccTabId[] = [
    'server',
    'weather',
    'sessions',
    'duration',
];

export const accMaxSessions = 10;

export const accSessionTypes: AccSessionType[] = ['P', 'Q', 'R'];

export function accFormFrom(source: AccFormSource): AccOverrideForm {
    return {
        server_name: source.server_name,
        password: '',
        clear_password: false,
        track: source.track,
        car_group: source.car_group,
        max_car_slots: String(source.max_car_slots),
        ambient_temp: String(source.ambient_temp),
        cloud_level: String(source.cloud_level),
        rain: String(source.rain),
        weather_randomness: String(source.weather_randomness),
        pre_race_waiting_time_seconds: String(
            source.pre_race_waiting_time_seconds,
        ),
        session_over_time_seconds: String(source.session_over_time_seconds),
        sessions: source.sessions.map((session) => ({
            hour_of_day: String(session.hour_of_day),
            day_of_weekend: String(session.day_of_weekend),
            time_multiplier: String(session.time_multiplier),
            session_type: session.session_type,
            session_duration_minutes: String(session.session_duration_minutes),
        })),
        until_enabled: false,
        until: '',
    };
}

export function toAccPayload(form: AccOverrideForm): AccOverridePayload {
    const { until_enabled: untilEnabled, until, ...rest } = form;

    return { ...rest, until: untilEnabled && until !== '' ? until : null };
}

export function newAccSession(): AccSessionForm {
    return {
        hour_of_day: '14',
        day_of_weekend: '3',
        time_multiplier: '1',
        session_type: 'R',
        session_duration_minutes: '20',
    };
}

export function accTabForError(key: string): AccTabId {
    if (
        [
            'server_name',
            'password',
            'track',
            'car_group',
            'max_car_slots',
        ].includes(key)
    ) {
        return 'server';
    }

    if (
        ['ambient_temp', 'cloud_level', 'rain', 'weather_randomness'].includes(
            key,
        )
    ) {
        return 'weather';
    }

    if (key === 'until') {
        return 'duration';
    }

    return 'sessions';
}

export function countAccErrorsByTab(keys: string[]): Record<AccTabId, number> {
    const counts: Record<AccTabId, number> = {
        server: 0,
        weather: 0,
        sessions: 0,
        duration: 0,
    };

    keys.filter((key) => key !== 'agent').forEach((key) => {
        counts[accTabForError(key)] += 1;
    });

    return counts;
}

export function isAccServerOpen(
    form: AccOverrideForm,
    passwordSet: boolean,
): boolean {
    return form.clear_password || (!passwordSet && form.password === '');
}
