import { SVGAttributes } from 'react';

/** Isotipo: un documento con una chispa (documentos + IA). Usa currentColor. */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M8 3h11l7 7v17a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z" stroke="currentColor" strokeWidth="2" strokeLinejoin="round" />
            <path d="M19 3v7h7" stroke="currentColor" strokeWidth="2" strokeLinejoin="round" />
            <path d="M16 14l1.4 3.6L21 19l-3.6 1.4L16 24l-1.4-3.6L11 19l3.6-1.4L16 14Z" fill="currentColor" />
        </svg>
    );
}
