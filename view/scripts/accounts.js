/* The Accounts card's dialogs (`view/partials/account-dialog.php` holds their
   contract). A role shows the scopes it has, and each list is ticked on its own:
   `write ⊆ read` is the server's to refuse on saving, in a sentence naming the
   types, since a tick that moved the other list took ticks nobody chose. A
   person is picked from `/search`, as an edge's target is, or named new. A save
   or a delete reloads the page, the rows being the server's drawing of the
   accounts, and a dialog left without saving opens again as it was. An address
   naming one, as a person's record screen does, opens it. */

/* A role shows the scopes it has, a narrowed scope its types, and a list's press
   says what it does next. */
function showScopes(form) {
  const role = form.elements.role.value;
  form.querySelector('[data-scope="write"]').hidden = role !== "editor";
  form.querySelector('[data-scope="read"]').hidden = role === "owner";
  form.querySelectorAll("[data-scope-narrow]").forEach((box) => {
    box.closest("[data-scope]").querySelector("[data-scope-types]").hidden = !box.checked;
  });
  form.querySelectorAll("[data-scope-all]").forEach((all) => {
    const some = all.closest("[data-scope-types]").querySelector("input:checked");
    all.textContent = some ? all.dataset.untick : all.dataset.tick;
  });
}

function mountAccount(form) {
  const shown = () => showScopes(form);
  form.addEventListener("change", shown);
  form.querySelectorAll("[data-scope-all]").forEach((all) => all.addEventListener("click", () => {
    tickAll(all);
    shown();
  }));
  form.addEventListener("submit", (event) => { event.preventDefault(); saveAccount(form); });
  form.addEventListener("reset", () => window.setTimeout(shown));
  form.closest("dialog").addEventListener("close", () => form.reset());
  mountRemove(form);
  const person = form.querySelector("[data-person]");
  if (person) mountPerson(person);
}

/* A list's press: every type unticked, or all ticked where none is. */
function tickAll(all) {
  const boxes = [...all.closest("[data-scope-types]").querySelectorAll("input")];
  const ticking = !boxes.some((box) => box.checked);
  boxes.forEach((box) => { box.checked = ticking; });
}

/* A scope is sent only where it stands and is narrowed; absent, it is every type. */
function saveAccount(form) {
  const body = new URLSearchParams({ email: form.elements.email.value, role: form.elements.role.value });
  form.querySelectorAll("[data-scope]").forEach((section) => {
    if (section.hidden || !section.querySelector("[data-scope-narrow]").checked) return;
    body.set(section.dataset.scope, [...section.querySelectorAll("[data-scope-types] input:checked")]
      .map((each) => each.value).join(" "));
  });
  ["person", "name"].forEach((name) => form.elements.namedItem(name) && body.set(name,
    form.elements.namedItem(name).value));
  const disabled = form.elements.namedItem("disabled");
  if (disabled) body.set("disabled", disabled.checked ? "1" : "0");
  answerAccount(form, fetch(form.dataset.accountForm, { method: form.dataset.method, body,
    headers: accountHeaders(form) }));
}

const accountHeaders = (form) => ({ "X-CSRF-Token": form.dataset.csrf, Accept: "application/json" });

async function answerAccount(form, sent) {
  const { ok, body } = await answered(sent);
  if (ok) return location.reload();
  form.querySelector("[data-account-error]").textContent = body.error ?? "";
}

/* Deleting asks once more, beside the sentence saying the person stays. */
function mountRemove(form) {
  const ask = form.querySelector("[data-account-remove-ask]");
  const removing = form.querySelector("[data-account-removing]");
  if (!ask) return;
  const remove = removing.querySelector("[data-account-remove]");
  ask.addEventListener("click", () => {
    ask.hidden = true;
    removing.hidden = false;
    remove.focus();
  });
  remove.addEventListener("click", () =>
    answerAccount(form, fetch(remove.dataset.accountRemove, { method: "POST", headers: accountHeaders(form) })));
  form.addEventListener("reset", () => {
    ask.hidden = false;
    removing.hidden = true;
    form.querySelector("[data-account-error]").textContent = "";
  });
}

/* The newest people first, before anything is typed, five at most, since the
   form stands under them; a person who holds an account already is not offered,
   and a name typed may be a new person. */
function mountPerson(person) {
  const form = person.closest("form");
  const search = person.querySelector("[data-person-search]");
  const options = person.querySelector("[data-person-options]");
  const chosen = person.querySelector("[data-person-chosen]");
  const find = person.querySelector("[data-person-find]");
  const choose = (id, name, label) => {
    form.elements.namedItem("person").value = id;
    form.elements.namedItem("name").value = name;
    person.querySelector("[data-person-label]").textContent = label;
    chosen.hidden = label === "";
    find.hidden = label !== "";
    label === "" ? search.focus() : form.elements.email.focus();
  };
  let typing = 0;
  search.addEventListener("focus", () => options.childElementCount === 0 && paintPeople(person, choose));
  search.addEventListener("input", () => {
    window.clearTimeout(typing);
    typing = window.setTimeout(() => paintPeople(person, choose), 300);
  });
  search.addEventListener("keydown", (event) => event.key === "Enter"
    && (event.preventDefault(), options.querySelector("button")?.click()));
  person.querySelector("[data-person-change]").addEventListener("click", () => choose("", "", ""));
  form.addEventListener("reset", () => {
    form.elements.namedItem("person").value = "";
    form.elements.namedItem("name").value = "";
    chosen.hidden = true;
    find.hidden = false;
    options.replaceChildren();
  });
}

async function paintPeople(person, choose) {
  const search = person.querySelector("[data-person-search]");
  const options = person.querySelector("[data-person-options]");
  const typed = search.value;
  const { body: answer } = await sought(search, new URLSearchParams({ q: typed, type: "Person" }));
  if (typed !== search.value) return;
  const held = new Set(JSON.parse(person.dataset.held));
  const named = fill(person.dataset.newWord, { name: typed.trim() });
  options.replaceChildren(...(answer.hits ?? []).filter((hit) => !held.has(hit.id)).slice(0, 5)
    .map((hit) => personOption(hit.glyph, hit.label, () => choose(hit.id, "", hit.label))),
    ...(typed.trim() === "" ? [] : [personOption("new", named, () => choose("", typed.trim(), named))]));
}

function personOption(glyph, label, take) {
  const option = Object.assign(document.createElement("button"), { type: "button", className: "option" });
  option.append(glyphMark(glyph), Object.assign(document.createElement("span"), { textContent: label }));
  option.addEventListener("click", take);
  return option;
}

/* The dialog an address names, as a person's record screen links it. */
function openNamedAccount() {
  const dialog = location.hash.startsWith("#account-") ? document.getElementById(location.hash.slice(1)) : null;
  if (!dialog?.matches("dialog.account-dialog")) return;
  history.replaceState(null, "", location.pathname + location.search);
  dialog.showModal();
}

document.querySelectorAll("[data-account-form]").forEach(mountAccount);
openNamedAccount();
