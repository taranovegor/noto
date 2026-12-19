/** Opens the local side of a conflict in a merged text. */
export const CONFLICT_START = '<<<<<<< Your edits';
/** Opens the text both sides started from. */
export const CONFLICT_BASE = '||||||| Original';
/** Separates the local side of a conflict from the server side. */
export const CONFLICT_SEPARATOR = '=======';
/** Closes the server side of a conflict. */
export const CONFLICT_END = '>>>>>>> Saved version';

/** Words the other side added, in CriticMarkup: {++words++}. */
export const SUGGESTED_INSERTION = /\{\+\+([\s\S]*?)\+\+\}/;
/** Words the other side removed, in CriticMarkup: {--words--}. */
export const SUGGESTED_DELETION = /\{--([\s\S]*?)--\}/;

// One suggested change: a deletion, an insertion, or a deletion the insertion replaces it with.
const SUGGESTION_GROUP = new RegExp(
  `${SUGGESTED_DELETION.source}(?:${SUGGESTED_INSERTION.source})?|${SUGGESTED_INSERTION.source}`,
  'g',
);

export interface MergeResult<T> {
  value: T;
  /** Number of places where both sides changed the same lines. */
  conflicts: number;
}

/** Tells whether a text still holds conflict blocks or suggested changes. */
export function hasConflictMarkers(text: string): boolean {
  return (
    new RegExp(ANY_CONFLICT.source, 'm').test(text) ||
    SUGGESTED_INSERTION.test(text) ||
    SUGGESTED_DELETION.test(text)
  );
}

function escapeRegExp(text: string): string {
  return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

// A conflict block from its first marker line to its last. Every version is optional:
// a side that deleted the lines is empty, and blocks written before the base version
// was stored have no base section.
const CONFLICT_BLOCK_SOURCE =
  `${escapeRegExp(CONFLICT_START)}\\n(?:([\\s\\S]*?)\\n)?` +
  `(${escapeRegExp(CONFLICT_BASE)}\\n(?:([\\s\\S]*?)\\n)?)?` +
  `${escapeRegExp(CONFLICT_SEPARATOR)}\\n(?:([\\s\\S]*?)\\n)?${escapeRegExp(CONFLICT_END)}`;

const LEADING_CONFLICT = new RegExp(`^${CONFLICT_BLOCK_SOURCE}(?:\\n|$)`);
const ANY_CONFLICT = new RegExp(`^${CONFLICT_BLOCK_SOURCE}`, 'gm');

/** A conflict block at the start of a text, with its three versions. */
export interface ParsedConflict {
  raw: string;
  base: string;
  mine: string;
  theirs: string;
}

/** Reads the conflict block the text starts with, or returns null. */
export function parseConflict(text: string): ParsedConflict | null {
  const match = LEADING_CONFLICT.exec(text);
  if (!match) return null;

  const mine = match[1] ?? '';
  // Without a base section, the local text stands in for it: every change is the other side's.
  const base = match[2] === undefined ? mine : (match[3] ?? '');

  return { raw: match[0], base, mine, theirs: match[4] ?? '' };
}

/** Replaces each conflict block and suggested change in a text with its local version. */
function keepMineInConflicts(text: string): string {
  return text
    .replace(ANY_CONFLICT, (_block, mine: string | undefined) => mine ?? '')
    .replace(new RegExp(SUGGESTED_INSERTION.source, 'g'), '')
    .replace(new RegExp(SUGGESTED_DELETION.source, 'g'), '$1');
}

// The opening line of a fenced code block: its fence is group 1.
const FENCE_OPEN = /^ {0,3}(`{3,}|~{3,})/;

/**
 * Splits a text into the units the line merge compares: lines, except that a whole
 * conflict block and a whole fenced code block are one unit each. A change then never
 * splits a conflict left open in the local text, and never puts markers or suggested
 * changes inside code, where Markdown would show them as plain text.
 */
function mergeUnits(text: string): string[] {
  const lines = text.split('\n');
  const units: string[] = [];

  for (let i = 0; i < lines.length; i++) {
    const line = lines[i];

    if (line === CONFLICT_START) {
      const match = LEADING_CONFLICT.exec(lines.slice(i).join('\n'));
      if (match) {
        const block = match[0].replace(/\n$/, '');
        units.push(block);
        i += block.split('\n').length - 1;
        continue;
      }
    }

    const fence = FENCE_OPEN.exec(line)?.[1];
    if (fence) {
      // The block runs to a fence line of the same character and at least the same
      // length, or to the end of the text when it is never closed.
      const close = new RegExp(`^ {0,3}${fence[0] === '`' ? '`' : '~'}{${fence.length},}\\s*$`);
      let end = i + 1;
      while (end < lines.length && !close.test(lines[end])) end++;
      units.push(lines.slice(i, end + 1).join('\n'));
      i = end;
      continue;
    }

    units.push(line);
  }

  return units;
}

// Characters that start Markdown block syntax (heading, list, quote, code) at a line start.
const BLOCK_SYNTAX = /^[^\p{L}\p{N}\s]/u;
// The Markdown block syntax a line starts with: headings, list items, quotes, task boxes.
const LINE_PREFIX = /^(?:\s*(?:#{1,6}|[-*+]|\d+[.)]|>)\s+)*(?:\[[ xX]\]\s+)?/;

/** Tells whether a change right after lineSoFar would touch the line's Markdown syntax. */
function touchesLineSyntax(lineSoFar: string, sides: string[]): boolean {
  const prefix = LINE_PREFIX.exec(lineSoFar)?.[0] ?? '';
  const rest = lineSoFar.slice(prefix.length);
  // Inside an unfinished prefix, such as the first "#" of "## title".
  if (rest !== '' && !/[\p{L}\p{N}]/u.test(rest)) return true;

  return rest === '' && sides.some((side) => BLOCK_SYNTAX.test(side));
}

/**
 * Writes a conflict as the local text with the other side's changes suggested inline
 * in CriticMarkup, or returns null when a change crosses a line or touches the Markdown
 * syntax a line starts with: inline marks cannot carry those.
 */
function inlineSuggestions(base: string, mine: string, theirs: string): string | null {
  // Code takes no marks: a change in a code block always becomes a conflict block.
  if ([base, mine, theirs].some((side) => side.split('\n').some((line) => FENCE_OPEN.test(line))))
    return null;

  let text = '';

  for (const part of mergeWords(base, mine, theirs)) {
    if (part.kind === 'text') {
      text += part.text;
      continue;
    }

    const sides = [part.base, part.mine, part.theirs];
    if (sides.some((side) => side.includes('\n') || /\{\+\+|\+\+\}|\{--|--\}/.test(side)))
      return null;

    const lineSoFar = text.slice(text.lastIndexOf('\n') + 1);
    if (touchesLineSyntax(lineSoFar, [part.mine, part.theirs])) return null;
    // Inside inline code, or a change that opens or closes it.
    if ((lineSoFar.split('`').length - 1) % 2 === 1 || sides.some((side) => side.includes('`')))
      return null;

    if (isInsertion(part)) {
      text += part.mine + (part.theirs ? `{++${part.theirs}++}` : '');
    } else {
      text += (part.mine ? `{--${part.mine}--}` : '') + (part.theirs ? `{++${part.theirs}++}` : '');
    }
  }

  return text;
}

/**
 * Pairs of indexes of equal items (lines or words) in a and b that form their
 * longest common subsequence, in increasing order.
 */
function commonLines(a: string[], b: string[]): Array<[number, number]> {
  let start = 0;
  while (start < a.length && start < b.length && a[start] === b[start]) start++;

  let endA = a.length;
  let endB = b.length;
  while (endA > start && endB > start && a[endA - 1] === b[endB - 1]) {
    endA--;
    endB--;
  }

  const rows = endA - start;
  const cols = endB - start;
  // lengths[i * (cols + 1) + j]: LCS length of a[start + i..endA) and b[start + j..endB)
  const lengths = new Uint32Array((rows + 1) * (cols + 1));
  for (let i = rows - 1; i >= 0; i--) {
    for (let j = cols - 1; j >= 0; j--) {
      lengths[i * (cols + 1) + j] =
        a[start + i] === b[start + j]
          ? lengths[(i + 1) * (cols + 1) + j + 1] + 1
          : Math.max(lengths[(i + 1) * (cols + 1) + j], lengths[i * (cols + 1) + j + 1]);
    }
  }

  const pairs: Array<[number, number]> = [];
  for (let i = 0; i < start; i++) pairs.push([i, i]);

  let i = 0;
  let j = 0;
  while (i < rows && j < cols) {
    if (a[start + i] === b[start + j]) {
      pairs.push([start + i, start + j]);
      i++;
      j++;
    } else if (lengths[(i + 1) * (cols + 1) + j] >= lengths[i * (cols + 1) + j + 1]) {
      i++;
    } else {
      j++;
    }
  }

  for (let k = 0; k < a.length - endA; k++) pairs.push([endA + k, endB + k]);

  return pairs;
}

/** A place where the three texts differ, as the slices each of them has there. */
interface Chunk {
  base: string[];
  mine: string[];
  theirs: string[];
}

function same(a: string[], b: string[]): boolean {
  return a.length === b.length && a.every((item, i) => item === b[i]);
}

/**
 * Lines up two texts that both started from base (as lines or words): items all three
 * keep come as strings, and each place in between as a chunk with the three slices.
 */
function diff3(o: string[], a: string[], b: string[]): Array<string | Chunk> {
  const inA = new Map(commonLines(o, a));
  const inB = new Map(commonLines(o, b));

  const result: Array<string | Chunk> = [];
  let io = 0;
  let ia = 0;
  let ib = 0;

  for (;;) {
    // The next base item that both sides kept.
    let stable = io;
    while (stable < o.length && !(inA.has(stable) && inB.has(stable))) stable++;

    const endA = stable < o.length ? inA.get(stable)! : a.length;
    const endB = stable < o.length ? inB.get(stable)! : b.length;

    const chunk = { base: o.slice(io, stable), mine: a.slice(ia, endA), theirs: b.slice(ib, endB) };
    if (chunk.base.length + chunk.mine.length + chunk.theirs.length > 0) result.push(chunk);

    if (stable >= o.length) break;

    result.push(o[stable]);
    io = stable + 1;
    ia = endA + 1;
    ib = endB + 1;
  }

  return result;
}

/**
 * Widens each conflict to the whole Markdown blocks it touches: the lines up to the
 * nearest blank line on both sides go into all three versions. Conflicts in one block
 * join. Markdown then reads each conflict as a block of its own.
 */
function widenToBlocks(items: Array<string | Chunk>): Array<string | Chunk> {
  const result: Array<string | Chunk> = [];
  // A version that ends with a blank line already ends at a block boundary.
  const endsBlock = (lines: string[]) =>
    lines.length === 0 || lines[lines.length - 1].trim() === '';

  for (let i = 0; i < items.length; i++) {
    const item = items[i];
    if (typeof item === 'string') {
      result.push(item);
      continue;
    }

    const before: string[] = [];
    for (
      let last = result[result.length - 1];
      typeof last === 'string' && last.trim() !== '';
      last = result[result.length - 1]
    ) {
      before.unshift(result.pop() as string);
    }

    const chunk: Chunk = {
      base: [...before, ...item.base],
      mine: [...before, ...item.mine],
      theirs: [...before, ...item.theirs],
    };
    while (i + 1 < items.length && !(endsBlock(item.mine) && endsBlock(item.theirs))) {
      const next = items[i + 1];
      if (typeof next === 'string') {
        if (next.trim() === '') break;
        chunk.base.push(next);
        chunk.mine.push(next);
        chunk.theirs.push(next);
      } else {
        chunk.base.push(...next.base);
        chunk.mine.push(...next.mine);
        chunk.theirs.push(...next.theirs);
      }
      i++;
    }

    result.push(chunk);
  }

  return result;
}

/**
 * Merges two texts that both started from base, line by line.
 * A place that only one side changed takes that change. A place that both sides
 * changed differently keeps the three versions of its Markdown blocks between
 * conflict markers, in git's diff3 style.
 */
export function mergeText(base: string, mine: string, theirs: string): MergeResult<string> {
  // Trailing blank lines and spaces carry no content: the web client trims them on save
  // and other writers may not, so a difference there alone is no change.
  const [b, m, t] = [base.trimEnd(), mine.trimEnd(), theirs.trimEnd()];
  if (m === t || t === b) return { value: mine, conflicts: 0 };
  if (m === b) return { value: theirs, conflicts: 0 };

  const items: Array<string | Chunk> = [];
  for (const item of diff3(mergeUnits(b), mergeUnits(m), mergeUnits(t))) {
    if (typeof item === 'string') items.push(item);
    else if (same(item.mine, item.base)) items.push(...item.theirs);
    else if (same(item.theirs, item.base) || same(item.mine, item.theirs)) items.push(...item.mine);
    else items.push(item);
  }

  const out: string[] = [];
  for (const item of widenToBlocks(items)) {
    if (typeof item === 'string') {
      out.push(item);
    } else {
      // A conflict still open in the local text stays as it is unless the new change
      // touches it too; then its local version takes part, so conflicts never nest.
      const flat = (lines: string[]) => keepMineInConflicts(lines.join('\n')).split('\n');
      const inline = inlineSuggestions(
        flat(item.base).join('\n'),
        flat(item.mine).join('\n'),
        flat(item.theirs).join('\n'),
      );
      if (inline !== null) {
        out.push(...inline.split('\n'));
        continue;
      }

      out.push(
        CONFLICT_START,
        ...flat(item.mine),
        CONFLICT_BASE,
        ...flat(item.base),
        CONFLICT_SEPARATOR,
        ...flat(item.theirs),
        CONFLICT_END,
      );
    }
  }

  const value = out.join('\n');

  // Conflicts left open in the local text count too.
  const conflicts =
    (value.match(ANY_CONFLICT)?.length ?? 0) + (value.match(SUGGESTION_GROUP)?.length ?? 0);

  return { value, conflicts };
}

// Whitespace and each punctuation mark are tokens of their own, so "one," and "one" share a word.
const WORD_SPLIT = /(\s+|[^\p{L}\p{N}\s])/u;

function words(text: string): string[] {
  return text.split(WORD_SPLIT).filter((token) => token !== '');
}

/** Text the merge settled, or a place the change made elsewhere touches, with the three versions there. */
export type WordMergePart =
  { kind: 'text'; text: string } | { kind: 'change'; base: string; mine: string; theirs: string };

/**
 * Merges a conflict word by word. Words only the local side changed stay as plain text;
 * each place the other side changed becomes a change to review.
 */
export function mergeWords(base: string, mine: string, theirs: string): WordMergePart[] {
  const parts: WordMergePart[] = [];
  const pushText = (text: string) => {
    const last = parts[parts.length - 1];
    if (last?.kind === 'text') last.text += text;
    else parts.push({ kind: 'text', text });
  };

  for (const item of diff3(words(base), words(mine), words(theirs))) {
    if (typeof item === 'string') {
      pushText(item);
    } else if (same(item.theirs, item.base) || same(item.mine, item.theirs)) {
      pushText(item.mine.join(''));
    } else {
      parts.push({
        kind: 'change',
        base: item.base.join(''),
        mine: item.mine.join(''),
        theirs: item.theirs.join(''),
      });
    }
  }

  // Whitespace alone between two changes joins them, so one change covers a phrase.
  const joined: WordMergePart[] = [];
  parts.forEach((part, k) => {
    const prev = joined[joined.length - 1];
    const next = parts[k + 1];
    if (
      part.kind === 'text' &&
      part.text.trim() === '' &&
      prev?.kind === 'change' &&
      next?.kind === 'change'
    ) {
      prev.base += part.text;
      prev.mine += part.text;
      prev.theirs += part.text;
    } else if (part.kind === 'change' && prev?.kind === 'change') {
      prev.base += part.base;
      prev.mine += part.mine;
      prev.theirs += part.theirs;
    } else {
      joined.push({ ...part });
    }
  });

  return joined;
}

/**
 * Tells whether both sides only added words at a change, so taking the other side's
 * words keeps the local ones too.
 */
export function isInsertion(part: { base: string }): boolean {
  return part.base.trim() === '';
}

/**
 * Joins the merged parts back into the three versions, with the change at the given
 * index settled to text in all of them.
 */
export function settleWordChange(
  parts: WordMergePart[],
  index: number,
  text: string,
): { base: string; mine: string; theirs: string } {
  const result = { base: '', mine: '', theirs: '' };
  let change = 0;

  for (const part of parts) {
    if (part.kind === 'text') {
      result.base += part.text;
      result.mine += part.text;
      result.theirs += part.text;
    } else if (change++ === index) {
      result.base += text;
      result.mine += text;
      result.theirs += text;
    } else {
      result.base += part.base;
      result.mine += part.mine;
      result.theirs += part.theirs;
    }
  }

  return result;
}

/** A form merge: the merged form and the short fields both sides changed differently. */
export interface FormMergeResult<T> extends MergeResult<T> {
  /** For each short field both sides changed differently, the other side's value. The form keeps the local one. */
  fieldConflicts: Partial<T>;
}

function sameValue(a: unknown, b: unknown): boolean {
  return JSON.stringify(a) === JSON.stringify(b);
}

/**
 * Merges two versions of a form that both started from base.
 * Fields named in textFields merge line by line. Any other field takes the side that
 * changed it; when both changed it differently, the form keeps the local value and
 * the field becomes a conflict to resolve. A conflict from openConflicts stays open
 * while the form's value still differs from the other side's.
 */
export function mergeForm<T extends object>(
  base: T,
  mine: T,
  theirs: T,
  textFields: ReadonlyArray<keyof T>,
  openConflicts: Partial<T> = {},
): FormMergeResult<T> {
  const value = { ...mine };
  const fieldConflicts: Partial<T> = {};
  let conflicts = 0;

  for (const key of Object.keys(mine) as Array<keyof T>) {
    const b = base[key];
    const m = mine[key];
    const t = theirs[key];

    if (textFields.includes(key) && typeof m === 'string' && typeof t === 'string') {
      const merged = mergeText(typeof b === 'string' ? b : '', m, t);
      value[key] = merged.value as T[keyof T];
      conflicts += merged.conflicts;
    } else if (sameValue(m, b)) {
      value[key] = t;
    } else if (!sameValue(m, t) && (!sameValue(t, b) || key in openConflicts)) {
      fieldConflicts[key] = t;
    }
  }

  return { value, conflicts: conflicts + Object.keys(fieldConflicts).length, fieldConflicts };
}
