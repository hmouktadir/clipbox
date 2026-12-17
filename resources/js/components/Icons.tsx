import type { SVGProps } from 'react';

/** Petites icônes dessinées à la main (trait de 1,6 px, 20 × 20), toujours décoratives. */
type IconProps = SVGProps<SVGSVGElement>;

function Icon({ children, ...props }: IconProps) {
    return (
        <svg
            viewBox="0 0 20 20"
            width="18"
            height="18"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.6"
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
            focusable="false"
            {...props}
        >
            {children}
        </svg>
    );
}

export function SunIcon(props: IconProps) {
    return (
        <Icon {...props}>
            <circle cx="10" cy="10" r="3.2" />
            <path d="M10 2.5v1.8M10 15.7v1.8M2.5 10h1.8M15.7 10h1.8M4.7 4.7l1.3 1.3M14 14l1.3 1.3M4.7 15.3 6 14M14 6l1.3-1.3" />
        </Icon>
    );
}

export function MoonIcon(props: IconProps) {
    return (
        <Icon {...props}>
            <path d="M15.8 12.4A6.5 6.5 0 0 1 7.6 4.2a6.5 6.5 0 1 0 8.2 8.2Z" />
        </Icon>
    );
}

export function DownloadIcon(props: IconProps) {
    return (
        <Icon {...props}>
            <path d="M10 3v9.5M6 8.8l4 3.9 4-3.9M4 15.5h12" />
        </Icon>
    );
}

export function SearchIcon(props: IconProps) {
    return (
        <Icon {...props}>
            <circle cx="8.8" cy="8.8" r="5" />
            <path d="m12.6 12.6 4 4" />
        </Icon>
    );
}

export function RetryIcon(props: IconProps) {
    return (
        <Icon {...props}>
            <path d="M15.5 10a5.5 5.5 0 1 1-1.7-4" />
            <path d="M14.4 2.8v3.6h-3.6" />
        </Icon>
    );
}

export function StopIcon(props: IconProps) {
    return (
        <Icon {...props}>
            <rect x="5.5" y="5.5" width="9" height="9" rx="1.2" />
        </Icon>
    );
}

export function TrashIcon(props: IconProps) {
    return (
        <Icon {...props}>
            <path d="M4 6h12M8 6V4.2h4V6M5.5 6l.7 10h7.6l.7-10" />
        </Icon>
    );
}

/** Points d'entrée et de sortie : la marque de ClipBox. */
export function LogoMark(props: IconProps) {
    return (
        <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false" {...props}>
            <path d="M8 3H4v18h4" fill="none" stroke="var(--c-accent)" strokeWidth="2.6" strokeLinejoin="round" />
            <path d="M16 3h4v18h-4" fill="none" stroke="var(--c-accent)" strokeWidth="2.6" strokeLinejoin="round" />
            <rect x="9" y="9" width="6" height="6" rx="1" fill="currentColor" />
        </svg>
    );
}
