import { useEffect, useRef, useState } from 'react';
import { Mark } from '@tiptap/core';
import type { Editor } from '@tiptap/core';
import { SUGGESTED_DELETION, SUGGESTED_INSERTION } from '../utils';
import styles from './MergeConflict.module.css';
import { ConflictButtons } from './FieldSuggestion';

const INSERTION = 'suggestedInsertion';
const DELETION = 'suggestedDeletion';

function leading(pattern: RegExp): RegExp {
  return new RegExp(`^${pattern.source}`);
}

/** Words a change made elsewhere adds, waiting for Accept or Reject. Stored as {++words++}. */
export const SuggestedInsertion = Mark.create({
  name: INSERTION,

  inclusive: false,

  parseHTML() {
    return [{ tag: 'ins[data-suggestion]' }];
  },

  renderHTML() {
    return ['ins', { 'data-suggestion': 'insertion', class: styles.added }, 0];
  },

  parseMarkdown: (token, helpers) =>
    helpers.applyMark(INSERTION, helpers.parseInline(token.tokens ?? [])),

  renderMarkdown: (node, helpers) => `{++${helpers.renderChildren(node)}++}`,

  markdownTokenizer: {
    name: INSERTION,
    level: 'inline',
    start: (src: string) => src.indexOf('{++'),
    tokenize: (src, _tokens, lexer) => {
      const match = leading(SUGGESTED_INSERTION).exec(src);
      if (!match) return undefined;

      return {
        type: INSERTION,
        raw: match[0],
        text: match[1],
        tokens: lexer.inlineTokens(match[1]),
      };
    },
  },
});

/** Words a change made elsewhere removes, waiting for Accept or Reject. Stored as {--words--}. */
export const SuggestedDeletion = Mark.create({
  name: DELETION,

  inclusive: false,

  parseHTML() {
    return [{ tag: 'del[data-suggestion]' }];
  },

  renderHTML() {
    return ['del', { 'data-suggestion': 'deletion', class: styles.removed }, 0];
  },

  parseMarkdown: (token, helpers) =>
    helpers.applyMark(DELETION, helpers.parseInline(token.tokens ?? [])),

  renderMarkdown: (node, helpers) => `{--${helpers.renderChildren(node)}--}`,

  markdownTokenizer: {
    name: DELETION,
    level: 'inline',
    start: (src: string) => src.indexOf('{--'),
    tokenize: (src, _tokens, lexer) => {
      const match = leading(SUGGESTED_DELETION).exec(src);
      if (!match) return undefined;

      return {
        type: DELETION,
        raw: match[0],
        text: match[1],
        tokens: lexer.inlineTokens(match[1]),
      };
    },
  },
});

/**
 * Accepts or rejects the suggested change at pos: the run of suggested words around it
 * in its paragraph. Accept drops the suggested deletions and keeps the insertions;
 * Reject does the opposite. Either way the marks go, and the words left are plain text.
 */
export function resolveSuggestion(editor: Editor, pos: number, accept: boolean): void {
  const { state } = editor;
  const insertion = state.schema.marks[INSERTION];
  const deletion = state.schema.marks[DELETION];
  const $pos = state.doc.resolve(pos);
  const start = $pos.start();

  const runs: Array<Array<{ from: number; to: number; inserted: boolean }>> = [];
  let current: Array<{ from: number; to: number; inserted: boolean }> | null = null;
  $pos.parent.forEach((child, offset) => {
    const inserted = insertion.isInSet(child.marks) !== undefined;
    const deleted = deletion.isInSet(child.marks) !== undefined;
    if (!inserted && !deleted) {
      current = null;
      return;
    }
    if (!current) {
      current = [];
      runs.push(current);
    }
    current.push({ from: start + offset, to: start + offset + child.nodeSize, inserted });
  });

  const run = runs.find((pieces) => pieces[0].from <= pos && pos <= pieces[pieces.length - 1].to);
  if (!run) return;

  const tr = state.tr;
  for (const piece of run) {
    if (piece.inserted === accept)
      tr.removeMark(piece.from, piece.to, piece.inserted ? insertion : deletion);
  }
  for (const piece of [...run].reverse()) {
    if (piece.inserted !== accept) tr.delete(piece.from, piece.to);
  }
  editor.view.dispatch(tr);
  editor.commands.focus();
}

interface PopoverState {
  pos: number;
  top: number;
  left: number;
}

/** How long the buttons stay after the pointer leaves the change, in ms. */
const HIDE_DELAY = 350;

/**
 * Shows Accept and Reject under a suggested change while the pointer is over it,
 * or after a tap on it. Render inside a positioned container around the editor.
 */
export function SuggestionPopover({ editor }: { editor: Editor | null }) {
  const [popover, setPopover] = useState<PopoverState | null>(null);
  const containerRef = useRef<HTMLDivElement>(null);
  const hideTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  useEffect(() => {
    if (!editor) return;
    const dom = editor.view.dom;

    const cancelHide = () => {
      if (hideTimer.current) clearTimeout(hideTimer.current);
      hideTimer.current = null;
    };
    const scheduleHide = () => {
      cancelHide();
      hideTimer.current = setTimeout(() => setPopover(null), HIDE_DELAY);
    };

    const show = (event: Event) => {
      const target = (event.target as HTMLElement | null)?.closest<HTMLElement>(
        '[data-suggestion]',
      );
      const anchor = containerRef.current?.parentElement;
      if (!target || !anchor) return;

      cancelHide();
      const rect = target.getBoundingClientRect();
      const base = anchor.getBoundingClientRect();
      setPopover({
        pos: editor.view.posAtDOM(target, 0),
        top: rect.bottom - base.top,
        left: rect.left - base.left,
      });
    };
    const leave = (event: Event) => {
      if ((event.target as HTMLElement | null)?.closest('[data-suggestion]')) scheduleHide();
    };

    dom.addEventListener('mouseover', show);
    dom.addEventListener('click', show);
    dom.addEventListener('mouseout', leave);

    return () => {
      cancelHide();
      dom.removeEventListener('mouseover', show);
      dom.removeEventListener('click', show);
      dom.removeEventListener('mouseout', leave);
    };
  }, [editor]);

  const act = (accept: boolean) => {
    if (!editor || !popover) return;
    resolveSuggestion(editor, popover.pos, accept);
    setPopover(null);
  };

  return (
    <div ref={containerRef}>
      {popover && (
        <div
          role="toolbar"
          aria-label="Suggested change"
          className={styles.floating}
          style={{ top: popover.top, left: popover.left }}
          onMouseEnter={() => {
            if (hideTimer.current) clearTimeout(hideTimer.current);
          }}
          onMouseLeave={() => setPopover(null)}
        >
          <ConflictButtons
            onAccept={() => act(true)}
            onReject={() => act(false)}
            rejectTitle="Keep your text"
          />
        </div>
      )}
    </div>
  );
}
