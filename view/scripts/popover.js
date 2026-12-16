/* The popover every screen opens, under or over what it is about, and what keeps
   it there: the place it takes, the arrow from it to what opened it, how it follows
   a scroll and a change of room, and how a press outside closes it. Loaded before
   `app.js` and the islands, which call these as they mount. */

/* Between a popover and what opened it, which its arrow reaches across. */
const ARROW_ROOM = 9;

/* Popovers: one at a time, under the element that opened it, or over it where it
   does not fit under and more room is, covering what it is about only where that leaves it less room
   than it takes itself (`placement`); left-aligned to it, pushed back
   inside the viewport sideways, and capped at that room, since a search's hits
   arrive after it is placed. An outside press (`dismissing`) and Escape close it; a press on the
   element that opened it is left to that element, whose click opens or closes.
   One showing a secret is locked and holds the page as a dialog does: a press outside reaches nothing,
   since another opener or a link would take the secret with it.
   It hangs at the end of the page, where Tab out of it would land past
   everything, so Tab goes round inside it (`cycle`) and Escape is the keyboard's way out. */
function popover(anchor, content, wide = false) {
  document.querySelector(".popover[data-shared]")?.dispatchEvent(new Event("close"));
  const element = Object.assign(document.createElement("div"), { className: "popover" + (wide ? " is-wide" : "") });
  element.dataset.shared = "";
  element.tabIndex = -1;
  element.setAttribute("role", "dialog");
  element.append(...content);
  document.body.append(element);
  Object.assign(element.style, placement(anchor, element.getBoundingClientRect()));
  const unanchor = anchored(anchor, element, (at) => Object.assign(element.style, at));
  const locked = () => element.dataset.locked !== undefined;
  const escape = (event) => event.key === "Escape" && !locked() && (event.preventDefault(), close(), anchor.focus());
  /* From the press on, since a select opens and a field takes the focus before the click. */
  const held = ["mousedown", "click"];
  const hold = (event) => locked() && !element.contains(event.target)
    && (event.preventDefault(), event.stopPropagation());
  const close = () => {
    element.remove();
    unanchor();
    undismiss();
    document.removeEventListener("keydown", escape, true);
    held.forEach((type) => document.removeEventListener(type, hold, true));
  };
  const undismiss = dismissing((node) => element.contains(node) || anchor.contains(node) || locked(), close);
  element.addEventListener("close", close);
  element.addEventListener("keydown", (event) => cycle(event, element));
  document.addEventListener("keydown", escape, true);
  held.forEach((type) => document.addEventListener(type, hold, true));
  return { element, close };
}

/* The arrow from a popover to what opened it: a square on its corner, half of it over the popover's edge, and
   beside the popover rather than in it, since the popover scrolls what it holds and would cut it off; a dialog
   holds its own, being alone in the page's top layer. It points at the anchor's middle, or near its start
   where the anchor is wide, a record's field, since the popover hangs from there; kept off the popover's
   corners, and gone where the popover stands over its anchor. Returns what points it anew, once the
   popover moved, and what removes it. */
function arrowed(anchor, element) {
  const arrow = Object.assign(document.createElement("span"), { className: "popover-arrow" });
  const holder = element.matches("dialog") ? element : element.parentElement;
  arrow.setAttribute("aria-hidden", "true");
  holder === element ? element.append(arrow) : element.after(arrow);
  const point = () => {
    const at = anchor.getBoundingClientRect();
    const box = element.getBoundingClientRect();
    const [x, y] = heldAt(holder);
    const left = Math.max(box.left + 16, Math.min(at.left + Math.min(at.width / 2, 28), box.right - 16));
    arrow.dataset.side = box.top >= at.bottom ? "under" : box.bottom <= at.top ? "over" : "";
    arrow.style.left = x + left + "px";
    arrow.style.top = y + (arrow.dataset.side === "over" ? box.bottom : box.top) + "px";
  };
  point();
  return { point, remove: () => arrow.remove() };
}

/* A placed popover kept at its anchor, its arrow with it: pointed anew once each place is drawn, which an
   island does a moment after it is told. Returns what ends both. */
function anchored(anchor, element, apply) {
  const arrow = arrowed(anchor, element);
  const unfollow = following(anchor, element, (at) => {
    apply(at);
    Promise.resolve().then(arrow.point);
  });
  return () => {
    arrow.remove();
    unfollow();
  };
}

function cycle(event, element) {
  if (event.key !== "Tab") return;
  const stops = [...element.querySelectorAll("a[href], button, input, select, textarea, [tabindex='0']")]
    .filter((each) => !each.disabled && each.type !== "hidden" && each.getClientRects().length > 0);
  const first = stops[0];
  const last = stops.at(-1);
  const at = document.activeElement;
  if (!first || (at !== element && at !== (event.shiftKey ? first : last))) return;
  event.preventDefault();
  (event.shiftKey ? last : first).focus();
}

/* An outside press closes what is open. A mouse closes it as it presses and its click goes on, so the next
   cell opens at once. A finger closes it as it lifts and its click stops there, since a table on a phone holds
   nothing to tap that opens nothing; a finger that scrolls lifts with no tap. Returns what stops listening. */
function dismissing(inside, close) {
  const swallow = (event) => (event.preventDefault(), event.stopPropagation(), disarm());
  const disarm = () => ["click", "pointerdown", "keydown"].forEach((type) =>
    document.removeEventListener(type, type === "click" ? swallow : disarm, true));
  const press = (event) => event.pointerType === "mouse" && !inside(event.target) && close();
  const lift = (event) => event.pointerType !== "mouse" && !inside(event.target)
    && (["click", "pointerdown", "keydown"].forEach((type) =>
      document.addEventListener(type, type === "click" ? swallow : disarm, true)), close());
  document.addEventListener("pointerdown", press, true);
  document.addEventListener("pointerup", lift, true);
  return () => {
    document.removeEventListener("pointerdown", press, true);
    document.removeEventListener("pointerup", lift, true);
  };
}

/* In the page's coordinates and not the screen's, so the page scrolling leaves it
   at its field. The room is what the visual viewport shows, since a phone's
   keyboard covers the window's foot without shrinking it. Over the field it hangs
   by its own bottom edge, so hits arriving later grow it away from the field. A
   field taller than the room on either side of it, a cell of thirty chips, would
   hold it in a strip: there it stands in the middle of what is seen, over the
   field. The width is the document's, since the window's counts the scrollbar
   and a popover pushed under it widens the page. */
const SIDES = { under: "none", over: "translateY(-100%)", middle: "translateY(-50%)" };

function placement(anchor, box = { width: 0, height: 0 }, side = null) {
  const at = anchor.getBoundingClientRect();
  const seen = window.visualViewport;
  const under = seen.offsetTop + seen.height - at.bottom - ARROW_ROOM - 8;
  const over = at.top - seen.offsetTop - ARROW_ROOM - 8;
  const most = Math.max(under, over);
  side ??= box.height > most && at.height > most ? "middle"
    : box.height <= under || under >= over ? "under" : "over";
  const left = Math.max(8, Math.min(at.left, document.documentElement.clientWidth - box.width - 8));
  const top = { under: at.bottom + ARROW_ROOM, over: at.top - ARROW_ROOM,
    middle: seen.offsetTop + seen.height / 2 }[side];
  const room = { under, over, middle: seen.height - 16 }[side];
  return { left: window.scrollX + left + "px", top: window.scrollY + top + "px",
    maxHeight: room + "px", transform: SIDES[side] };
}

/* What a place in the window lies at in what holds it: the page, as a popover is held, or a dialog, which
   is fixed and scrolls its own content. */
function heldAt(holder) {
  if (holder === document.body) return [window.scrollX, window.scrollY];
  const frame = holder.getBoundingClientRect();
  return [holder.scrollLeft - frame.left - holder.clientLeft, holder.scrollTop - frame.top - holder.clientTop];
}

/* Over the middle of the anchor and inside the window's width, in the coordinates of what holds it. */
function centred(anchor, element, holder) {
  const at = anchor.getBoundingClientRect();
  const box = element.getBoundingClientRect();
  const left = Math.max(8, Math.min(at.left + (at.width - box.width) / 2,
    document.documentElement.clientWidth - box.width - 8));
  const [x, y] = heldAt(holder);
  return { left: x + left + "px", top: y + at.top + (at.height - box.height) / 2 + "px" };
}

/* The paper scrolls under the page, not the page, so a popover goes along with its
   anchor as any container scrolls, on the side it stands and as tall as it was
   placed, since only its place changes. A keyboard coming up or going changes the
   room, so it is placed anew, side and height, by all it holds. So does a phone's
   bar sliding away under a scroll, which not every browser reports as a resize.
   `apply` takes the place, as the element's own style or as an island's binding.
   Returns what stops the following. */
function following(anchor, element, apply) {
  let room = window.visualViewport.height;
  const resize = () => {
    room = window.visualViewport.height;
    apply(placement(anchor, { width: element.offsetWidth,
      height: Math.max(element.offsetHeight, element.scrollHeight) }));
  };
  const move = () => {
    if (window.visualViewport.height !== room) return resize();
    const side = Object.keys(SIDES).find((each) => SIDES[each] === element.style.transform);
    const { left, top } = placement(anchor, element.getBoundingClientRect(), side);
    apply({ left, top });
  };
  document.addEventListener("scroll", move, true);
  window.visualViewport.addEventListener("resize", resize);
  return () => {
    document.removeEventListener("scroll", move, true);
    window.visualViewport.removeEventListener("resize", resize);
  };
}
