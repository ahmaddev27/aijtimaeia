import type { ImgHTMLAttributes } from 'react';

type AppLogoIconProps = Omit<
    ImgHTMLAttributes<HTMLImageElement>,
    'src' | 'srcSet' | 'alt'
> & {
    /** Empty when the visible app name sits next to the emblem. */
    alt?: string;
    /** Rendered width for the srcSet choice; the default fits the small sidebar and header uses. */
    sizes?: string;
};

export default function AppLogoIcon({
    alt = '',
    sizes = '32px',
    className,
    ...props
}: AppLogoIconProps) {
    return (
        <img
            {...props}
            src="/icons/emblem-192.png"
            srcSet="/icons/emblem-64.png 64w, /icons/emblem-192.png 192w"
            sizes={sizes}
            alt={alt}
            width={192}
            height={192}
            decoding="async"
            className={className}
        />
    );
}
