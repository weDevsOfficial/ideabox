import React, { useEffect, useState } from 'react';

const FALLBACK_LOGO = '/images/logo.svg';

type Props = Omit<React.ImgHTMLAttributes<HTMLImageElement>, 'src'> & {
  src?: string | null;
};

/**
 * Logo image that falls back to the bundled logo when the configured URL
 * fails to load (e.g. an external file that was moved or deleted).
 */
export default function SiteLogo({ src, onError, ...props }: Props) {
  const [current, setCurrent] = useState(src || FALLBACK_LOGO);

  useEffect(() => {
    setCurrent(src || FALLBACK_LOGO);
  }, [src]);

  return (
    <img
      {...props}
      src={current}
      onError={(event) => {
        if (current !== FALLBACK_LOGO) {
          setCurrent(FALLBACK_LOGO);
        }
        onError?.(event);
      }}
    />
  );
}
