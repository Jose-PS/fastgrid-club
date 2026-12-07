export type AccConfigForm = {
    track_id: number | '';
    category: string;
    custom_title: string;
};

export const MAX_TITLE_LENGTH = 255;

export function firstMissingAccField(
    form: Pick<AccConfigForm, 'track_id' | 'category'>,
): 'track_id' | 'category' | null {
    if (form.track_id === '') {
        return 'track_id';
    }

    if (form.category === '') {
        return 'category';
    }

    return null;
}
