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
            <legend className="mb-2 text-sm font-medium">{legend}</legend>
            <div className="flex rounded-md border border-line bg-paper p-1 sm:inline-flex">
                {options.map((option) => (
                    <label
                        key={option.value}
                        className="flex-1 cursor-pointer rounded px-3 py-1.5 text-center text-sm whitespace-nowrap sm:flex-none sm:px-3.5 font-medium text-muted transition-colors hover:text-ink has-checked:bg-surface has-checked:text-ink has-checked:shadow-[0_0_0_1px_var(--c-line)] has-focus-visible:outline-2 has-focus-visible:outline-offset-1 has-focus-visible:outline-accent"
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
