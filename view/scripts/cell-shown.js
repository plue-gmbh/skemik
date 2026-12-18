/* How a pending value is drawn in its cell, as `view/partials/cell.php` draws the saved one, so a save changes
   no look. What only the server knows waits for it: a price's currency, a prose field's shortening and where a
   link leads. Every word it shows is handed in by the island that mounts it. */

const DURATION = /^P(?:(\d+)Y)?(?:(\d+)M)?(?:(\d+)W)?(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/;
const UNIT_WORDS = ["years", "months", "weeks", "days", "hours", "minutes", "seconds"];
const MOMENTS = ["date", "date_time", "date_or_time"];

const spanOf = (className, textContent) => Object.assign(document.createElement("span"), { className, textContent });

function cellShown(field, value, terms, language, words) {
  if (field.kind === "boolean") return switchShown(value, words);
  if (value === null || (Array.isArray(value) && value.length === 0)) return spanOf("", "—");
  if (field.kind === "select") return picksShown([].concat(value), terms);
  if (Array.isArray(value)) return listShown(field, value, terms, language, words);
  return spanOf("", typeof value === "number" ? numberShown(value, language)
    : field.kind === "duration" ? durationShown(String(value), words)
    : MOMENTS.includes(field.kind) ? momentShown(String(value), language)
    : String(value));
}

function switchShown(value, words) {
  const both = document.createDocumentFragment();
  const drawn = spanOf("switch" + (value ? " is-on" : ""), "");
  drawn.setAttribute("aria-hidden", "true");
  drawn.append(document.createElement("i"));
  both.append(drawn, spanOf("visually-hidden", words[value ? "cell.yes" : "cell.no"]));
  return both;
}

function picksShown(picks, terms) {
  const pills = picks.map((term) => spanOf("pill", terms[term] ?? term));
  if (pills.length === 1) return pills[0];
  const span = spanOf("chips", "");
  pills.forEach((pill, index) => span.append(...(index === 0 ? [] : [spanOf("visually-hidden", ", ")]), pill));
  return span;
}

/* A wall time as a person writes one, a space after the day and no seconds where they are none. */
const wallShown = (value) => String(value).replace(/^(\d{4}-\d\d-\d\dT\d\d:\d\d):00$/, "$1").replace("T", " ");

/* As `Admin\Moments` words it. A day known to its month or year stays as written, and so does one no calendar
   holds, which the save refuses: some browsers would count it on into the next month. */
function momentShown(value, language) {
  const [, day, time] = /^(\d{4}-\d\d-\d\d)(?:[T ](\d\d:\d\d)(?::\d\d)?)?$/.exec(value) ?? [];
  const at = new Date(`${day}T${time ?? "00:00"}:00Z`);
  if (Number.isNaN(at.getTime()) || !at.toISOString().startsWith(day)) return wallShown(value);
  return new Intl.DateTimeFormat(language, { dateStyle: "medium", timeStyle: time ? "short" : undefined,
    timeZone: "UTC" }).format(at);
}

/* As `Admin\Moments` says from when to when, its ends worded already. */
function spanShown(from, through, words) {
  if (from === null && through === null) return null;
  if (through === null) return fill(words["cell.from"], { date: from });
  if (from === null) return fill(words["cell.until"], { date: through });
  return [...new Set([from, through])].join("–");
}

const numberShown = (value, language) => new Intl.NumberFormat(language, { maximumFractionDigits: 20,
  useGrouping: Math.abs(value) >= 10000 }).format(value);

/* As `Admin\Cells` draws it, `2 Std.`: the stored `PT2H` reads as a code to most people. */
function durationShown(value, words) {
  const parts = DURATION.exec(value);
  return parts ? UNIT_WORDS.flatMap((unit, index) => (parts[index + 1] === undefined ? []
    : [fill(words["duration." + unit], { n: parts[index + 1] })])).join(" ") : value;
}

function listShown(field, value, terms, language, words) {
  if (field.edge) {
    const span = spanOf("chips", "");
    value.forEach((item) => span.append(chipShown(item, language, words)));
    return span;
  }
  if (field.kind !== "objects") return spanOf("", value.map(String).join(", "));
  const read = rowReader(field, terms, language, words);
  const name = (row) => rowName(row, field, words, read);
  if (value.some((row) => name(row) && read.said(row) !== null)) {
    return pairsShown(value.filter(name).map((row) => [name(row), read.said(row)]));
  }
  return spanOf("", value.map(name).filter((each) => each).join(", ")
    || fill(words["cell.entries"], { n: value.length }));
}

/* Rows holding a value beside their name, both said to a screen reader. */
function pairsShown(pairs) {
  const span = spanOf("pairs", "");
  pairs.forEach(([name, value], index) => {
    const pair = spanOf("pair", "");
    pair.append(spanOf("pair-name", name));
    if (value !== null) pair.append(spanOf("visually-hidden", ": "), spanOf("pair-value", value));
    span.append(...(index === 0 ? [] : [spanOf("visually-hidden", ", ")]), pair);
  });
  return span;
}

/* How `Admin\Cells` reads a row: a key as its word, a number in the chrome's spelling and a time to the minute,
   and beside its name the first group of its `said` keys it holds any of, as a range with its unit after it,
   midnight to midnight as closed, and the days it is valid unless they name it. */
function rowReader(field, terms, language, words) {
  const key = (row, name) => {
    const held = row?.[name];
    if (typeof held === "number") return numberShown(held, language);
    if (typeof held !== "string" || held === "") return null;
    return field.choices[name] ? terms[held] ?? held
      : field.kinds[name] === "time" ? held.replace(/^(\d\d:\d\d):00$/, "$1")
      : field.kinds[name] === "date" ? momentShown(held, language) : held;
  };
  const dates = (row) => (field.keys.includes("validThrough")
    ? spanShown(key(row, "validFrom"), key(row, "validThrough"), words) : null);
  const said = (row) => {
    const held = (keys) => keys.map((each) => key(row, each)).filter((part) => part !== null);
    const parts = field.said.map(held).find((group) => group.length > 0) ?? [];
    const unit = key(row, "unitCode");
    const range = parts.length === 0 ? null
      : parts.length === 2 && parts.every((part) => part === "00:00") ? words["cell.closed"]
      : [...new Set(parts)].join("–") + (unit === null ? "" : " " + unit);
    const days = key(row, field.bearing[0] ?? "name") === null ? null : dates(row);
    const both = [range, days].filter((part) => part !== null);
    return both.length === 0 ? null : both.join(" · ");
  };
  return { key, said, dates };
}

/* A row without its bearing key is named by the days it is valid, as `Admin\Cells` names it. */
function rowName(row, field, words, read) {
  const key = (row?.name ?? null) === null ? field.bearing[0] : "name";
  const name = row?.[key];
  if (name?.label !== undefined) return name.gone ? words["cell.gone"] : name.label;
  return read.key(row, key) ?? read.dates(row) ?? "";
}

function chipShown(item, language, words) {
  if (item.gone) return spanOf("chip is-gone", words["cell.gone"]);
  const chip = spanOf("chip", "");
  const mark = glyphMark(item.glyph);
  chip.append(mark, spanOf("chip-label", item.label));
  if (item.preview) {
    mark.after(Object.assign(document.createElement("img"), { className: "chip-preview", src: item.preview, alt: "" }));
  }
  const says = saysShown({ ...item.hints, ...item.qualifiers }, language, words);
  if (says !== "") chip.append(spanOf("chip-says", says));
  return chip;
}

/* What an edge says of its target as `Admin\Cells` draws it, „CTO · 2021–2024“, its description last;
   another locale's words stand over the ones it was written with. */
function saysShown(said, language, words) {
  const spelt = (key) => {
    const value = said[key];
    if (typeof value === "number") return numberShown(value, language);
    if (typeof value !== "string") return "";
    return key.endsWith("Date") ? momentShown(value, language) : value;
  };
  const span = spanShown(spelt("startDate") || null, spelt("endDate") || null, words) ?? "";
  return [spelt("roleName"), spelt("name"), span, spelt("membershipNumber"),
    spelt("membershipPointsEarned"), spelt("description")].filter((part) => part !== "").join(" · ");
}
