import { Choice, Field } from '@/components/admin/server-override/fields';
import { Input } from '@/components/ui/input';
import { useT } from '@/hooks/use-t';
import type { AccConfigForm } from '@/lib/acc-config-form';
import type { AccProposalTrack } from '@/types/proposals';

export function AccConfigFields({
    idPrefix,
    tracks,
    categories,
    data,
    errors,
    onChange,
}: {
    idPrefix: string;
    tracks: AccProposalTrack[];
    categories: string[];
    data: AccConfigForm;
    errors: Record<string, string | undefined>;
    onChange: (patch: Partial<AccConfigForm>) => void;
}) {
    const t = useT();

    const trackLabel = (id: string): string => {
        const track = tracks.find((item) => String(item.id) === id);

        if (!track) {
            return id;
        }

        return `${track.display}${track.isDlc ? ` · ${t('props.dlc')}` : ''}`;
    };

    return (
        <div className="grid gap-5">
            <Choice
                id={`${idPrefix}-track`}
                label={t('props.circuit')}
                value={data.track_id === '' ? '' : String(data.track_id)}
                values={tracks.map((track) => String(track.id))}
                labelFor={trackLabel}
                error={errors.track_id}
                onChange={(value) => onChange({ track_id: Number(value) })}
            />
            <Choice
                id={`${idPrefix}-category`}
                label={t('admin.accOverride.carGroup')}
                value={data.category}
                values={categories}
                labelFor={(category) =>
                    t(`admin.accOverride.group.${category}`)
                }
                error={errors.category}
                onChange={(category) => onChange({ category })}
            />
            <Field
                label={t('admin.defaultConfig.titleLabel')}
                htmlFor={`${idPrefix}-title`}
                hint={t('admin.defaultConfig.titleHelp')}
                error={errors.custom_title}
            >
                <Input
                    id={`${idPrefix}-title`}
                    autoComplete="off"
                    value={data.custom_title}
                    aria-invalid={errors.custom_title ? true : undefined}
                    onChange={(event) =>
                        onChange({ custom_title: event.target.value })
                    }
                />
            </Field>
        </div>
    );
}
