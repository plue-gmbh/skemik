/* The cell editor component (`view/partials/cell-editor.php` holds its template
   and contract), one for the table and the record screen alike; the value it
   leaves pending is drawn by `cell-shown.js`. It ends once: a blur that follows
   Enter must not commit a second time. Every word it shows is handed in by the
   island that mounts it. */

const UNITS = ["Y", "M", "W", "D", "H", "m", "S"];
const INPUTS = { text: "text", link: "url", number: "number", date: "text",
  date_time: "datetime-local", date_or_time: "text", time: "time", select: "text" };
const MOVES = { Enter: null, ArrowDown: [1, 0], ArrowUp: [-1, 0], Tab: [0, 1] };
/* The eight hits `Admin\SearchController` answers, as `.option` draws them, which arrive after placing. */
const HITS_ROOM = 330;

/* Which editor a field opens: in the cell, or one of the popovers. A select on
   the world's list has no options and edits as text that suggests the list; a
   link that takes a file of the library opens a popover offering it. */
const modeOf = (field) => (field.prose ? "prose" : field.edge ? "edge" : field.kind === "objects" ? "objects"
  : field.refers ? "refer" : field.kind === "select" && field.options.length > 0 ? "select"
  : field.many ? "list" : field.key in field.files ? "link" : "input");

/* The install's wall clock to the minute, as a `datetime-local` input holds it. */
function nowIn(zone) {
  const parts = Object.fromEntries(new Intl.DateTimeFormat("en-GB", { timeZone: zone, year: "numeric",
    month: "2-digit", day: "2-digit", hour: "2-digit", minute: "2-digit", hourCycle: "h23" })
    .formatToParts(new Date()).map((part) => [part.type, part.value]));
  return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
}

const cellEditor = {
  template: "#cell-editor-template",
  components: { edgePicker, listPicker, objectsPicker, referPicker, linkPicker },
  props: ["editing", "words", "language"],
  emits: ["commit", "cancel"],
  data() {
    const parts = DURATION.exec(this.editing.value ?? "") ?? [];
    const first = UNITS.findIndex((unit, index) => parts[index + 1] !== undefined);
    const mode = modeOf(this.editing.field);
    const offered = mode === "input" && this.editing.field.kind === "date_time" && !this.editing.value
      ? nowIn(this.editing.zone) : null;
    const shown = this.editing.field.kind === "date_or_time" && this.editing.value ? wallShown(this.editing.value)
      : named(this.editing.field, this.editing.terms, this.editing.value);
    const draft = mode === "select" && this.editing.field.many ? [...(this.editing.value ?? [])]
      : ["input", "prose"].includes(mode) ? offered ?? shown ?? ""
      : mode === "select" ? this.editing.value ?? null : undefined;
    /* By the field from the first render, since a picker takes focus as it mounts,
       before its popover is measured and placed. */
    return { mode, draft, amount: first < 0 ? "" : Number(parts[first + 1]), unit: first < 0 ? "H" : UNITS[first],
      units: UNITS, finished: false, place: placement(this.editing.cell), touched: false, offered };
  },
  /* A duration held in two units shows its first: left untouched it stays as held. */
  watch: {
    amount() { this.touched = true; },
    unit() { this.touched = true; },
  },
  computed: {
    type() { return INPUTS[this.editing.field.kind]; },
    many() { return this.editing.field.many; },
  },
  mounted() {
    if (this.mode === "input") {
      this.$refs.input.focus();
      return;
    }
    this.place = this.placed();
    this.$nextTick(() => { this.unfollow = this.$refs.popover && anchored(this.editing.cell, this.$refs.popover,
      (at) => { this.place = { ...this.place, ...at }; }); });
    /* Left by a press elsewhere, the cell takes the focus back where it stands: the press is about another place. */
    this.undismiss = dismissing((node) => this.$refs.popover?.contains(node), () => this.finish(this.mode === "select"
      && !this.many ? undefined : this.mode === "prose" ? this.result() : this.draft, null, true));
    /* Two queries, since one selector list answers the first option in the document, pressed or not. */
    if (this.mode === "select") {
      this.$nextTick(() => (this.$refs.popover.querySelector("[aria-pressed=true]")
        ?? this.$refs.popover.querySelector(".option"))?.focus());
    }
    if (this.mode === "prose") this.$nextTick(() => this.$refs.prose.focus());
  },
  unmounted() {
    this.unfollow?.();
    this.undismiss?.();
  },
  methods: {
    /* A picker that searches is placed by the height its hits grow it to, so a row near the foot opens it above. */
    placed() {
      const box = this.$refs.popover.getBoundingClientRect();
      const searching = ["edge", "link", "refer"].includes(this.mode) && !this.editing.words;
      return placement(this.editing.cell, { width: box.width, height: box.height + (searching ? HITS_ROOM : 0) });
    },
    /* An empty time offers now: Enter or the button takes it, and passing through leaves the field empty. */
    result(taken = false) {
      const kind = this.editing.field.kind;
      if (!taken && this.offered !== null && this.draft === this.offered) return null;
      if (kind === "duration" && !this.touched) return this.editing.value ?? null;
      if (kind === "duration") {
        const amount = Number(this.amount);
        const unit = this.unit === "m" ? "M" : this.unit;
        return amount > 0 ? "P" + ("HmS".includes(this.unit) ? "T" : "") + amount + unit : null;
      }
      if (this.draft === "" || this.draft === null) return null;
      const number = Number(this.draft);
      return kind === "number" && Number.isFinite(number) ? number
        : coded(this.editing.field, this.editing.terms, this.draft);
    },
    /* The clock read again, since the editor may have stood open a while. Pressing it keeps the input
       focused, so the editor is not left before the click lands. */
    takeNow() {
      this.draft = nowIn(this.editing.zone);
      this.finish(this.result(true), null);
    },
    finish(value, move, pressed = false) {
      if (this.finished) return;
      this.finished = true;
      value === undefined ? this.$emit("cancel", pressed) : this.$emit("commit", value, move, pressed);
    },
    key(event) {
      if (event.key === "Escape") {
        event.preventDefault();
        return this.finish(undefined, null);
      }
      const back = event.shiftKey && event.key === "Tab";
      const toUnit = event.key === "Tab" && !back && event.target.classList.contains("duration-amount");
      if (!(event.key in MOVES) || toUnit || event.target.tagName === "SELECT") return;
      event.preventDefault();
      this.finish(this.result(event.key === "Enter"), back ? [0, -1] : MOVES[event.key]);
    },
    left(event) {
      if (!event.currentTarget.contains(event.relatedTarget)) this.finish(this.result(), null);
    },
    /* A list keeps its order: a term chosen again goes to the end. */
    pick(token) {
      if (!this.many) return this.finish(token, null);
      this.draft = this.draft.includes(token) ? this.draft.filter((each) => each !== token) : [...this.draft, token];
    },
    pressed(token) {
      return this.many ? this.draft.includes(token) : token === this.draft;
    },
    choose(event) {
      if (event.key === "Escape") {
        event.preventDefault();
        return this.finish(undefined, null);
      }
      if (this.mode !== "select") return cycle(event, this.$refs.popover);
      const options = [...this.$refs.popover.querySelectorAll(".option")];
      const index = options.indexOf(document.activeElement);
      if (event.key === "Tab" && !this.many) {
        event.preventDefault();
        this.finish(undefined, null);
      } else if (event.key === "ArrowDown" || event.key === "ArrowUp") {
        event.preventDefault();
        const step = event.key === "ArrowDown" ? 1 : -1;
        options[(index + step + options.length) % options.length].focus();
      } else {
        cycle(event, this.$refs.popover);
      }
    },
  },
};

/* A specialisation's fields stand on a record marked as that kind and on no other. */
function showKinds(row, kinds) {
  row.querySelectorAll("[data-of-kind]").forEach((cell) => {
    cell.toggleAttribute("data-off", ![].concat(kinds ?? []).includes(cell.dataset.ofKind));
  });
}
