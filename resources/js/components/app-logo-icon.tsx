import type { ImgHTMLAttributes } from 'react';

type AppLogoIconProps = Omit<
    ImgHTMLAttributes<HTMLImageElement>,
    'src' | 'srcSet' | 'alt'
> & {
    /** Empty when the visible app name sits next to the emblem. */
    alt?: string;
};

export default function AppLogoIcon({
    alt = '',
    className,
    ...props
}: AppLogoIconProps) {
    return (
        <img
            {...props}
            src="/icons/emblem-192.png"
            srcSet="/icons/emblem-64.png 64w, /icons/emblem-192.png 192w"
            sizes="(min-width: 640px) 96px, 80px"
            alt={alt}
            width={192}
            height={192}
            decoding="async"
            className={className}
        />
    );
}
