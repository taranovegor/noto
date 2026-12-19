import { useEffect, useMemo } from 'react';
import { mergeAttributes, Node } from '@tiptap/core';
import { NodeViewWrapper, ReactNodeViewRenderer } from '@tiptap/react';
import type { NodeViewProps } from '@tiptap/react';
import {
  CONFLICT_BASE,
  CONFLICT_END,
  CONFLICT_SEPARATOR,
  CONFLICT_START,
  isInsertion,
  mergeWords,
  parseConflict,
  settleWordChange,
} from '../utils';
import styles from './MergeConflict.module.css';
import { ConflictButtons } from './FieldSuggestion';

interface ConflictAttrs {
  base: string;
  mine: string;
  theirs: string;
}

function trimEnd(text: string): string {
  return text.replace(/\n+$/, '');
}

/** The fence lines around a code block, and the code between them. */
interface Fenced {
  open: string;
  code: string;
  close: string;
}

function splitFence(text: string): Fenced | null {
  const lines = trimEnd(text).split('\n');
  if (lines.length < 2) return null;
  const open = lines[0];
  const close = lines[lines.length - 1];
  if (!/^ {0,3}(`{3,}|~{3,})/.test(open) || !/^ {0,3}(`{3,}|~{3,})\s*$/.test(close)) return null;

  return { open, code: lines.slice(1, -1).join('\n'), close };
}

/**
 * When all three versions are the same code block with different code, the view shows
 * only the code, as a code block: the fence lines are Markdown, not content.
 */
function codeConflict(attrs: ConflictAttrs): { open: string; close: string } | null {
  const sides = [attrs.base, attrs.mine, attrs.theirs].map(splitFence);
  if (sides.some((side) => side === null)) return null;
  const [first, ...rest] = sides as Fenced[];
  if (rest.some((side) => side.open !== first.open || side.close !== first.close)) return null;

  return { open: first.open, close: first.close };
}

/**
 * Shows the conflict as the user's text with the changes made elsewhere tracked in it:
 * words they replace struck out, their words underlined. Each change offers Accept
 * (take it) and Reject (keep the user's text) on hover or focus. Where both sides only
 * added words, Accept keeps both. Once no change is left, the block turns into the text.
 */
function MergeConflictView({ node, editor, getPos, updateAttributes }: NodeViewProps) {
  const attrs = node.attrs as ConflictAttrs;
  const fence = useMemo(() => codeConflict(attrs), [attrs]);
  // In a code block the words compared are the code's, and the fence goes back around them.
  const unwrap = (text: string) => (fence ? splitFence(text)!.code : trimEnd(text));
  const wrap = (text: string) => (fence ? `${fence.open}\n${text}\n${fence.close}` : text);
  const parts = useMemo(
    () => mergeWords(unwrap(attrs.base), unwrap(attrs.mine), unwrap(attrs.theirs)),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [attrs.base, attrs.mine, attrs.theirs, fence],
  );

  /** Turns the block into the given text. */
  const resolve = (text: string, focus: boolean) => {
    const pos = getPos();
    if (typeof pos !== 'number') return;

    const range = { from: pos, to: pos + node.nodeSize };
    // Insert the parsed blocks, not the document markdown parsing wraps them in:
    // a document with its own content rules (a heading first) may refuse that wrapper.
    const blocks = text.trim() === '' ? [] : (editor.markdown?.parse(text).content ?? []);
    const chain = focus ? editor.chain().focus() : editor.chain();
    if (blocks.length === 0) {
      chain.deleteRange(range).run();
    } else {
      chain.insertContentAt(range, blocks).run();
    }
  };

  const settle = (index: number, text: string) => {
    const next = settleWordChange(parts, index, text);
    if (parts.filter((part) => part.kind === 'change').length > 1) {
      updateAttributes({ base: wrap(next.base), mine: wrap(next.mine), theirs: wrap(next.theirs) });
      return;
    }
    resolve(wrap(next.mine), true);
  };

  // Versions that differ only in what the view leaves out, such as trailing blank lines,
  // offer nothing to pick: the block turns into the user's text by itself.
  const nothingToPick = !parts.some((part) => part.kind === 'change');
  useEffect(() => {
    if (!nothingToPick) return;
    // After the render, so the editor is not changed while React paints it.
    const timer = setTimeout(() => resolve(attrs.mine, false));
    return () => clearTimeout(timer);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [nothingToPick]);

  let change = 0;

  const content = parts.map((part, i) => {
    if (part.kind === 'text') return <span key={i}>{part.text}</span>;

    const index = change++;
    const insertion = isInsertion(part);
    const accepted = insertion ? part.mine + part.theirs : part.theirs;

    return (
      <span key={i} className={styles.change} tabIndex={0}>
        {part.mine &&
          (insertion ? (
            <span>{part.mine}</span>
          ) : (
            <del className={styles.removed}>{part.mine}</del>
          ))}
        {part.theirs && <ins className={styles.added}>{part.theirs}</ins>}
        <span className={styles.popover}>
          <ConflictButtons
            onAccept={() => settle(index, accepted)}
            onReject={() => settle(index, part.mine)}
            acceptTitle={insertion ? 'Add the saved words' : 'Take the saved version'}
            rejectTitle="Keep your text"
          />
        </span>
      </span>
    );
  });

  return (
    <NodeViewWrapper className={styles.conflict} contentEditable={false}>
      {fence ? (
        <pre className={styles.codeConflict}>
          <code>{content}</code>
        </pre>
      ) : (
        content
      )}
    </NodeViewWrapper>
  );
}

/**
 * A place where unsaved edits and a change made elsewhere touch the same lines.
 * Stored in Markdown between git-style diff3 conflict markers, which keeps it out of a save:
 * a text with markers cannot be saved.
 */
export const MergeConflict = Node.create({
  name: 'mergeConflict',

  group: 'block',

  atom: true,

  addAttributes() {
    return {
      base: { default: '' },
      mine: { default: '' },
      theirs: { default: '' },
    };
  },

  parseHTML() {
    return [{ tag: 'div[data-type="merge-conflict"]' }];
  },

  renderHTML({ HTMLAttributes }) {
    return ['div', mergeAttributes(HTMLAttributes, { 'data-type': 'merge-conflict' })];
  },

  parseMarkdown: (token) => ({
    type: 'mergeConflict',
    attrs: {
      base: token.base as string,
      mine: token.mine as string,
      theirs: token.theirs as string,
    },
  }),

  renderMarkdown: (node) => {
    const { base, mine, theirs } = (node.attrs ?? {}) as Partial<ConflictAttrs>;

    return [
      CONFLICT_START,
      ...(mine ? [mine] : []),
      CONFLICT_BASE,
      ...(base ? [base] : []),
      CONFLICT_SEPARATOR,
      ...(theirs ? [theirs] : []),
      CONFLICT_END,
    ].join('\n');
  },

  markdownTokenizer: {
    name: 'mergeConflict',
    level: 'block',
    start: (src: string) => src.indexOf(CONFLICT_START),
    tokenize: (src: string) => {
      const conflict = parseConflict(src);

      return conflict ? { type: 'mergeConflict', ...conflict } : undefined;
    },
  },

  addNodeView() {
    return ReactNodeViewRenderer(MergeConflictView);
  },
});
