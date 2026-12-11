/* A Markdown field's help on the record screen (`view/pages/record.php`): the
   marks put in or taken out at the cursor, code fencing the lines where the
   selection spans more than one, a web link and Insert link, in a bar at
   the top of the field's own frame, since they belong to the text and to nothing
   beside it; and the marks in colour where they are typed, through a mirror
   behind the textarea. No preview stands beside the field, so the text has the
   width while it is typed; what it renders as is the read mode's, drawn by the
   server after a save, since the renderer the `.html` uses is PHP's and a second
   one here would disagree with it some day. Each tool puts its text in through
   an `input` event, so the save bar sees it as typing. `view/scripts/app.js`
   owns what every screen shares — `popover`, `focusField`, `toast`, `fill`. */

const MARKS = { heading: ["## ", /^#{1,6} /], quote: ["> ", /^> ?/], bold: ["**"], italic: ["*"], code: ["`"] };

/* A line's mark on every line the selection touches, off again where each
   carries it; the heading is `##`, since the record's name is the page's `<h1>`,
   and a second press makes it `###` before a third takes it off, so a writer
   who never typed Markdown meets the levels. A cursor keeps its place in its
   line, a selection takes the lines. At the text's start no newline is looked
   for, since `lastIndexOf` reads -1 as 0. */
function prefix(area, mark, pattern) {
  const value = area.value;
  const from = area.selectionStart;
  const to = area.selectionEnd;
  const start = from === 0 ? 0 : value.lastIndexOf("\n", from - 1) + 1;
  const stop = value.indexOf("\n", Math.max(start, to > from ? to - 1 : to));
  const end = stop === -1 ? value.length : stop;
  const lines = value.slice(start, end).split("\n");
  const deeper = mark === "## " && lines.every((line) => line.startsWith("## "));
  const off = !deeper && lines.every((line) => pattern.test(line));
  const marked = lines.map((line) =>
    deeper ? "#" + line : off ? line.replace(pattern, "") : pattern.test(line) ? line : mark + line);
  area.setRangeText(marked.join("\n"), start, end, "select");
  if (from === to) {
    const at = Math.max(start, from + marked[0].length - lines[0].length);
    area.setSelectionRange(at, at);
  }
}

/* Marks around the selection, inside its blank edges since an asterisk beside
   a space is no emphasis; around nothing, a pair the cursor stands between; off
   again where the selection is already marked or stands inside the marks. A
   bold text is no italic one, but the second asterisk of an empty pair is its
   closing one. */
function wrap(area, marks) {
  const value = area.value;
  const from = area.selectionStart;
  const to = area.selectionEnd;
  const n = marks.length;
  const chosen = value.slice(from, to);
  const lead = chosen.length - chosen.trimStart().length;
  const trail = chosen.length - chosen.trimEnd().length;
  const inner = chosen.slice(lead, chosen.length - trail);
  const at = from + lead;
  const until = to - trail;
  const marked = (text, before) => text.length >= 2 * n && text.startsWith(marks) && text.endsWith(marks)
    && !(marks === "*" && ((text.length > 2 && text[1] === "*") || before === "*"));
  if (marked(inner, value[at - 1])) return area.setRangeText(inner.slice(n, -n), at, until, "select");
  if (marked(value.slice(at - n, until + n), value[at - n - 1])) {
    return area.setRangeText(inner, at - n, until + n, "select");
  }
  area.setRangeText(marks + inner + marks, at, until, "select");
  area.setSelectionRange(at + n, until + n);
}

/* A selection over more than one line is fenced whole, the fence on lines of its
   own, and unfenced again where the lines around it are a bare fence. */
function fence(area) {
  const value = area.value;
  const from = area.selectionStart;
  const to = area.selectionEnd;
  const start = from === 0 ? 0 : value.lastIndexOf("\n", from - 1) + 1;
  const stop = value.indexOf("\n", to);
  const end = stop === -1 ? value.length : stop;
  const lines = value.slice(start, end);
  if (/(^|\n)```\n$/.test(value.slice(0, start)) && /^\n```(\n|$)/.test(value.slice(end))) {
    return area.setRangeText(lines, start - 4, end + 4, "select");
  }
  area.setRangeText("```\n" + lines + "\n```", start, end, "select");
  area.setSelectionRange(start + 4, start + 4 + lines.length);
}

function mark(button) {
  const area = button.closest("[data-field]").querySelector("[data-prose]");
  const [marks, pattern] = MARKS[button.dataset.mark];
  const spans = area.value.slice(area.selectionStart, area.selectionEnd).includes("\n");
  button.dataset.mark === "code" && spans ? fence(area) : pattern ? prefix(area, marks, pattern) : wrap(area, marks);
  area.dispatchEvent(new Event("input", { bubbles: true }));
  focusField(area, button);
}

/* A web link around the selection, its address asked for; the address stands as
   the words where nothing is selected. The renderer allows the scheme, so one it
   refuses shows as plain words once read. */
function linkWeb(button, words) {
  const area = button.closest("[data-field]").querySelector("[data-prose]");
  const from = area.selectionStart;
  const to = area.selectionEnd;
  const input = Object.assign(document.createElement("input"), { type: "url", className: "popover-input",
    placeholder: "https://", autocomplete: "off" });
  input.setAttribute("aria-label", words["record.link_address"]);
  const label = Object.assign(document.createElement("p"), { className: "popover-label",
    textContent: words["record.link"] });
  const { element, close } = popover(button, [label, input]);
  input.addEventListener("keydown", (event) => {
    const address = input.value.trim();
    if (event.key !== "Enter" || address === "") return;
    event.preventDefault();
    area.setRangeText(`[${area.value.slice(from, to) || address}](${address})`, from, to, "end");
    area.dispatchEvent(new Event("input", { bubbles: true }));
    close();
    focusField(area, button);
  });
  focusField(input, element);
}

/* ⇢ Insert link: a record search across what this account may read, in
   the record's locale so a work is offered once, inserting `[selection or
   label](skemik:id)` at the cursor — a link that survives a slug change because
   it names the id. */
function insertLink(button, words) {
  const area = button.closest("[data-field]").querySelector("[data-prose]");
  const id = button.closest("[data-record]").dataset.record;
  const locale = JSON.parse(document.getElementById("sheet-data").textContent).rows
    .find((row) => row.id === id)?.locale ?? "";
  const from = area.selectionStart;
  const to = area.selectionEnd;
  const search = Object.assign(document.createElement("input"), { type: "search", className: "popover-input",
    placeholder: words["record.link_search"], autocomplete: "off" });
  search.setAttribute("aria-label", words["record.link_search"]);
  const list = Object.assign(document.createElement("div"), { className: "options" });
  const label = Object.assign(document.createElement("p"), { className: "popover-label",
    textContent: words["record.link_insert"] });
  const { element, close } = popover(button, [label, search, list]);
  const choose = (hit) => {
    const text = `[${area.value.slice(from, to) || hit.label}](skemik:${hit.id})`;
    area.setRangeText(text, from, to, "end");
    area.dispatchEvent(new Event("input", { bubbles: true }));
    close();
    focusField(area, button);
    toast(fill(words["record.link_done"], { label: hit.label }), button);
  };
  const paint = async () => {
    const typed = search.value;
    const { body } = typed.trim() === "" ? { body: {} }
      : await sought(search, new URLSearchParams({ q: typed, in: locale }));
    const hits = body.hits ?? [];
    if (typed !== search.value) return;
    list.replaceChildren(...hits.map((hit) => {
      const option = Object.assign(document.createElement("button"), { type: "button", className: "option" });
      option.append(glyphMark(hit.glyph), Object.assign(document.createElement("span"), { textContent: hit.label }),
        Object.assign(document.createElement("span"), { className: "option-term", textContent: hit.collection }));
      option.addEventListener("click", () => choose(hit));
      return option;
    }));
    if (hits.length === 0 && typed.trim() !== "") {
      list.append(Object.assign(document.createElement("p"), { className: "popover-hint",
        textContent: body.error ?? words["record.link_none"] }));
    }
  };
  let typing = 0;
  search.addEventListener("input", () => { window.clearTimeout(typing); typing = window.setTimeout(paint, 300); });
  search.addEventListener("keydown", (event) => {
    if (event.key === "Enter") list.querySelector("button")?.click();
  });
  focusField(search, element);
}

/* The marks as `Support\Markup` reads them, within one line: code first, since
   its marks are literal, then `***`, which the renderer reads as bold inside
   italic, then bold before italic, so `**` is never two `*`. */
const INLINE = new RegExp(["`[^`]+`", "\\*\\*\\*(?=\\S)[^*]+(?<=\\S)\\*\\*\\*",
  "\\*\\*(?=\\S)[^*]+(?<=\\S)\\*\\*", "(?<!\\*)\\*(?=\\S)[^*]+(?<=\\S)\\*(?!\\*)",
  "(?<!!)\\[[^\\]]+\\]\\([^)\\s]+\\)"].join("|"), "g");
const FENCE = /^```[^`]*$/;

function span(kind, ...content) {
  const element = Object.assign(document.createElement("span"), { className: "prose-" + kind });
  element.append(...content);
  return element;
}

function inline(line) {
  const parts = [];
  let at = 0;
  for (const found of line.matchAll(INLINE)) {
    const mark = found[0];
    const kind = mark[0] === "`" ? "code" : mark[0] === "[" ? "link" : mark.startsWith("**") ? "bold" : "italic";
    const both = mark.startsWith("***");
    parts.push(line.slice(at, found.index), both ? span("italic", span("bold", mark)) : span(kind, mark));
    at = found.index + mark.length;
  }
  parts.push(line.slice(at));
  return parts;
}

/* A fence and its lines are code and nothing inside them; a heading and a quote
   hold their inline marks, as the renderer reads them. A text ending in a
   newline has an empty last line in the textarea, which the `pre` lays out only
   around a character, so a zero-width space ends it. */
function painted(text) {
  const nodes = [];
  let fenced = false;
  text.split("\n").forEach((line, index) => {
    if (index > 0) nodes.push("\n");
    const fence = FENCE.test(line);
    if (fence) fenced = !fenced;
    if (fence || fenced) return nodes.push(span("code", line));
    if (/^#{1,6} /.test(line)) return nodes.push(span("heading", ...inline(line)));
    nodes.push(...(/^> /.test(line) ? [span("quote", ...inline(line))] : inline(line)));
  });
  nodes.push("​");
  return nodes;
}

/* The mirror: a `pre` behind the textarea carrying the same text with each mark
   in a span, the textarea's own text transparent over it with its caret kept.
   Same size and weight throughout, since a bolder or bigger run would wrap the
   mirror differently from the textarea and the marks would sit a line off; an
   italic is slanted only because no italic Inter is vendored, and a synthesised
   slant leaves every glyph its width. The mirror's width is the textarea's
   inside its border and scrollbar for the same reason, and it scrolls with it.
   Built here, so without script the textarea is a textarea. */
function mirror(area) {
  const pre = Object.assign(document.createElement("pre"), { className: "record-prose-mirror", lang: area.lang });
  pre.setAttribute("aria-hidden", "true");
  const paint = () => pre.replaceChildren(...painted(area.value));
  const follow = () => { pre.scrollTop = area.scrollTop; };
  area.addEventListener("input", paint);
  area.addEventListener("scroll", follow);
  /* Sized after the scroll, since a textarea dragged shorter scrolls before the observer sees it. The
     content box keeps its fraction of a pixel, which `clientWidth` rounds off: at some widths that
     fraction decides whether a word wraps. */
  new ResizeObserver(([entry]) => {
    const box = getComputedStyle(area);
    const width = entry.contentRect.width + parseFloat(box.paddingLeft) + parseFloat(box.paddingRight);
    const height = entry.contentRect.height + parseFloat(box.paddingTop) + parseFloat(box.paddingBottom);
    Object.assign(pre.style, { width: width + "px", height: height + "px" });
    follow();
  }).observe(area);
  area.before(pre);
  paint();
}

document.querySelectorAll(".record-prose-edit.is-markdown [data-prose]").forEach(mirror);

document.addEventListener("click", (event) => {
  const trigger = event.target.closest("[data-mark], [data-link], [data-link-insert]");
  if (!trigger) return;
  const words = JSON.parse(document.getElementById("sheet-data").textContent).words;
  if (trigger.dataset.mark !== undefined) mark(trigger);
  if (trigger.dataset.link !== undefined) linkWeb(trigger, words);
  if (trigger.dataset.linkInsert !== undefined) insertLink(trigger, words);
});
