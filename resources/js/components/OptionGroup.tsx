import { useId } from 'react';
import type { Option } from '../lib/api';

interface OptionGroupProps<V extends string> {
    legend: string;
    name: string;
    options: Option<V>[];
    value: V;
    onChange: (value: V) => void;
    error?: string | undefined;
}

/** Choix exclusif en segments : de vrais boutons radio (flèches du clavier), habillés. */
export function OptionGroup<V extends string>({ legend, name, options, value, onChange, error }: OptionGroupProps<V>) {
    const id = useId();

    return (
        <fieldset className="w-full sm:w-auto" aria-describedby={error ? `${id}-error` : undefined}>
            <legend className="mb-1.5 text-sm font-medium text-muted">{legend}</legend>
            <div className="flex flex-wrap gap-0.5 rounded-[6px] border border-line bg-paper p-0.5 sm:inline-flex">
                {options.map((option) => (
                    <label
                        key={option.value}
                        className="flex-1 cursor-pointer rounded-[4px] px-3 py-1.5 text-center text-sm font-medium whitespace-nowrap text-muted transition-colors hover:text-ink sm:flex-none sm:px-3.5 has-checked:bg-raised has-checked:text-ink has-checked:shadow-panel has-checked:ring-1 has-checked:ring-line has-focus-visible:outline-2 has-focus-visible:outline-offset-1 has-focus-visible:outline-accent"
                    >
                        <input
                            type="radio"
                            name={name}
                            value={option.value}
                            checked={option.value === value}
                            onChange={() => {
                                onChange(option.value);
                            }}
                            className="sr-only"
                        />
                        {option.label}
                    </label>
                ))}
            </div>
            {error ? (
                <p id={`${id}-error`} className="mt-1 text-xs text-danger">
                    {error}
                </p>
            ) : null}
        </fieldset>
    );
}
