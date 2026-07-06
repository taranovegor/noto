import { useRef, useEffect } from 'react';
import renderMathInElement from 'katex/contrib/auto-render';
import 'katex/dist/katex.min.css';

interface MathTextProps {
  text: string;
  className?: string;
}

/**
 * Renders card text with inline/display LaTeX. Card content is math-heavy, so
 * plain text would show raw "$V^T$"; KaTeX auto-render turns the delimited
 * fragments into formulas, matching how notes render math.
 */
export function MathText({ text, className }: MathTextProps) {
  const ref = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const el = ref.current;
    if (!el) return;

    el.textContent = text;
    try {
      renderMathInElement(el, {
        delimiters: [
          { left: '$$', right: '$$', display: true },
          { left: '\\[', right: '\\]', display: true },
          { left: '$', right: '$', display: false },
          { left: '\\(', right: '\\)', display: false },
        ],
        throwOnError: false,
      });
    } catch {
      // Malformed LaTeX falls back to the plain text already set above.
    }
  }, [text]);

  return <div ref={ref} className={className} />;
}
