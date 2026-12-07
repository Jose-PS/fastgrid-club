import { useForm } from '@inertiajs/react';
import { CircleAlert, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useT } from '@/hooks/use-t';
import { isDlcCategory } from '@/lib/acc-categories';
import { cn } from '@/lib/utils';
import { store } from '@/routes/proposals';
import type { AccProposalOptions } from '@/types/proposals';
import { fieldErrorClass, primaryButtonClass } from '../account-styles';
import { Badge } from '../ui/badge';
import { ToggleGroup, ToggleGroupItem } from '../ui/toggle-group';
import { TrackCombobox } from './track-combobox';

export function AccProposalForm({
    options,
    idPrefix = 'proposal',
}: {
    options: AccProposalOptions;
    idPrefix?: string;
}) {
    const t = useT();
    const form = useForm<{ track_id: number | ''; category: string }>({
        track_id: options.tracks[0]?.id ?? '',
        category: options.categories[0] ?? '',
    });
    const errors: Record<string, string | undefined> = form.errors;
    const proposalError = errors.proposal;

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (form.data.category === '') {
            form.setError('category', t('props.errCategory'));

            return;
        }

        form.clearErrors();
        form.post(store({ game: 'acc' }).url, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} noValidate className="grid gap-4.5">
            <div className="grid gap-1.5">
                <label
                    htmlFor={`${idPrefix}-track`}
                    className="text-sm font-semibold"
                >
                    {t('props.circuit')}
                </label>
                <TrackCombobox
                    id={`${idPrefix}-track`}
                    tracks={options.tracks}
                    value={form.data.track_id}
                    invalid={Boolean(form.errors.track_id)}
                    onChange={(trackId) => {
                        form.clearErrors('track_id');
                        form.setData('track_id', trackId);
                    }}
                />
                {form.errors.track_id ? (
                    <p role="alert" className={fieldErrorClass}>
                        {form.errors.track_id}
                    </p>
                ) : null}
            </div>
            <div className="grid gap-1.5">
                <span
                    id={`${idPrefix}-category-label`}
                    className="text-sm font-semibold"
                >
                    {t('props.category')}
                </span>
                <ToggleGroup
                    type="single"
                    variant="outline"
                    spacing={1}
                    aria-labelledby={`${idPrefix}-category-label`}
                    value={form.data.category}
                    onValueChange={(category) => {
                        if (category === '') {
                            return;
                        }

                        form.clearErrors('category');
                        form.setData('category', category);
                    }}
                    className="flex-wrap"
                >
                    {options.categories.map((category) => (
                        <ToggleGroupItem
                            key={category}
                            value={category}
                            className="min-h-11 gap-1.5"
                        >
                            {t(`props.group.${category}`)}
                            {isDlcCategory(category) ? (
                                <Badge variant="outline">
                                    {t('props.dlc')}
                                </Badge>
                            ) : null}
                        </ToggleGroupItem>
                    ))}
                </ToggleGroup>
                {form.errors.category ? (
                    <p role="alert" className={fieldErrorClass}>
                        {form.errors.category}
                    </p>
                ) : null}
            </div>
            {proposalError ? (
                <p
                    role="alert"
                    className={cn(fieldErrorClass, 'flex items-center gap-1.5')}
                >
                    <CircleAlert
                        className="size-4 flex-none"
                        aria-hidden="true"
                    />
                    {proposalError}
                </p>
            ) : null}
            <button
                type="submit"
                disabled={form.processing || options.tracks.length === 0}
                className={cn(
                    primaryButtonClass,
                    'min-h-12 justify-self-start',
                )}
            >
                <Plus className="size-[18px]" aria-hidden="true" />
                {t('props.submit')}
            </button>
        </form>
    );
}
