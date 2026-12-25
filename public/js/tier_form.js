/* Tier判定フォーム
   画面の選択を管理し、Tierの判定と型式の検索はサーバー（TierFormController）に問い合わせる。 */
(function () {
  "use strict";

  const { baseUrl, makers: MAKERS, selected: INITIAL } = window.TIER_FORM;
  const $ = id => document.getElementById(id);
  const typeIn = $("type"), trans = $("transmission"), hand = $("handle"), mileageIn = $("mileage"), cta = $("tierCta");

  // 選択状態。maker={id,name,country} / model={id,name} / grade={id,name,gen,type}
  const S = { maker: null, model: null, grade: null };
  let year = null;   // 年式（西暦）。null=未選択 / YEAR_UNKNOWN=不明
  const YEAR_UNKNOWN = 9999;
  const gradeLabel = g => g.name + "（" + g.gen + "・" + g.type + "）";

  /* ---------- 通信（一度取得した車種・グレードは再利用する） ---------- */
  const cache = new Map();
  async function getJson(path, params, useCache) {
    const url = baseUrl + path + (params ? "?" + new URLSearchParams(params) : "");
    if (useCache && cache.has(url)) return cache.get(url);
    const res = await fetch(url, { headers: { Accept: "application/json" } });
    if (!res.ok) throw new Error("HTTP " + res.status);
    const data = await res.json();
    if (useCache) cache.set(url, data);
    return data;
  }
  const fetchModels = maker => getJson("/makers/" + maker.id + "/models", null, true);
  const fetchGrades = model => getJson("/models/" + model.id + "/grades", null, true);

  /* ---------- 文字の正規化 ---------- */
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]));
  function normalizeForSearch(str) {
    return (str || "").normalize("NFKC").toLowerCase().replace(/[-‐‑‒–—―−－]/g, "").replace(/\s+/g, "");
  }
  const matches = (text, q) => !q || normalizeForSearch(text).includes(q);
  // 型式の照合キー。サーバー側（VehicleTypeSearch::key）と同じ規則
  const typeKey = s => (s || "").normalize("NFKC").toUpperCase().replace(/\s+/g, "").replace(/(カイ|改)$/, "").replace(/[-‐-―−－]/g, "");

  /* ---------- 車種のカナ行グルーピング（頭文字） ---------- */
  const KANA_ROWS = [
    ["ア行", "アイウエオ"], ["カ行", "カキクケコガギグゲゴ"], ["サ行", "サシスセソザジズゼゾ"], ["タ行", "タチツテトダヂヅデド"],
    ["ナ行", "ナニヌネノ"], ["ハ行", "ハヒフヘホバビブベボパピプペポ"], ["マ行", "マミムメモ"], ["ヤ行", "ヤユヨ"], ["ラ行", "ラリルレロ"], ["ワ行", "ワヲン"]
  ];
  const SMALL = { "ァ": "ア", "ィ": "イ", "ゥ": "ウ", "ェ": "エ", "ォ": "オ", "ッ": "ツ", "ャ": "ヤ", "ュ": "ユ", "ョ": "ヨ", "ヮ": "ワ", "ヴ": "ウ", "ヵ": "カ", "ヶ": "ケ" };
  const ROW_ORDER = ["英数"].concat(KANA_ROWS.map(r => r[0]));
  function kanaRow(name) {
    let ch = name.normalize("NFKC").charAt(0);
    ch = SMALL[ch] || ch;
    const row = KANA_ROWS.find(([, chars]) => chars.includes(ch));
    return row ? row[0] : "英数";
  }

  /* ---------- 年式（1964〜今年。1964は「昭和39年以前」） ---------- */
  const ERA_NAMES = ["令和", "平成", "昭和"];
  const eraOf = y => y >= 2019 ? "令和" : y >= 1989 ? "平成" : "昭和";
  const warekiOf = y => y >= 2019 ? "令和" + (y - 2018) + "年" : y >= 1989 ? "平成" + (y - 1988) + "年" : "昭和" + (y - 1925) + "年" + (y === 1964 ? "以前" : "");
  const YEAR_LIST = [];
  for (let y = new Date().getFullYear(); y >= 1964; y--) YEAR_LIST.push({ id: y, name: y + "年", era: eraOf(y), wareki: warekiOf(y) });
  const ERAS = { "昭和": [1926, 64], "平成": [1989, 31], "令和": [2019, 99] };
  const ERA_LETTER = { S: "昭和", H: "平成", R: "令和" };
  // 検索語が年を1つに特定できるとき（1996／平成8／S57／平成元）は西暦を返す。範囲外の和暦は -1、特定できなければ null
  function parseYear(raw) {
    const s = (raw || "").normalize("NFKC").replace(/\s+/g, "").toUpperCase();
    const m = s.match(/^(昭和|平成|令和|[SHR])(元|\d{1,2})年?$/);
    if (m) {
      const [base, max] = ERAS[ERA_LETTER[m[1]] || m[1]], n = m[2] === "元" ? 1 : parseInt(m[2], 10);
      return n < 1 || n > max ? -1 : base + n - 1;
    }
    return /^\d{4}年?$/.test(s) ? parseInt(s, 10) : null;
  }
  function setYear(value) {
    year = value;
    setPick("year", value === null ? "" : value === YEAR_UNKNOWN ? "年式不明" : value + "年（" + warekiOf(value) + "）");
    updateTier();
  }

  /* ---------- 選択内容の表示 ---------- */
  function setPick(kind, text) {
    const box = $("pick-" + kind);
    box.classList.toggle("filled", !!text);
    box.querySelector(".pick__text").textContent = text || "選択してください";
  }
  function applyState(overwriteType) {
    setPick("maker", S.maker && S.maker.name);
    setPick("model", S.model && S.model.name);
    setPick("grade", S.grade && gradeLabel(S.grade));
    syncType(overwriteType);
    updateTier();
  }

  /* ---------- 型式の自動入力（グレード選択時。手入力で上書きできる） ---------- */
  let autoType = "";
  function syncType(overwrite) {
    let next = S.grade ? (S.grade.type || "").trim().replace(/(ｶｲ|カイ)$/, "") : "";   // マスタ上の「ｶｲ」（改）は除く
    if (/^[-－]$/.test(next)) next = "";
    // 手入力した型式は残す。型式検索から選んだときだけ、選んだグレードの型式に置き換える
    if (typeIn.value === "" || typeIn.value === autoType || (overwrite && next)) { typeIn.value = next; autoType = next; }
    refreshTypeHint();
  }
  function refreshTypeHint() { $("typeHint").style.display = autoType && typeIn.value === autoType ? "block" : "none"; }

  /* ---------- Tier判定 ---------- */
  let judgeSeq = 0;
  async function updateTier() {
    const seq = ++judgeSeq;   // 後から出した問い合わせだけを画面に反映する
    if (!S.grade) {
      cta.classList.remove("is-visible");
      document.body.classList.remove("has-tier-cta");
      return;
    }
    cta.classList.add("is-loading");
    $("tierVehicle").textContent = S.maker.name + " " + S.model.name + " / " + gradeLabel(S.grade);
    try {
      const params = { grade_id: S.grade.id };
      if (trans.value) params.transmission = trans.value;
      if (hand.value) params.handle = hand.value;
      if (year !== null && year !== YEAR_UNKNOWN) params.year = year;
      if (mileageIn.value) params.mileage = mileageIn.value;
      const result = await getJson("/judge", params);
      if (seq !== judgeSeq) return;
      showTier(result.tier || 0, result.label, result.status === "conditional", tierNote(result));
    } catch (e) {
      if (seq !== judgeSeq) return;
      showTier(0, "判定エラー", false, "通信に失敗しました。もう一度選択してください。");
    }
    cta.classList.remove("is-loading");
    cta.classList.add("is-visible");
    document.body.classList.add("has-tier-cta");
  }
  function showTier(tier, label, conditional, note) {
    cta.dataset.tier = tier;
    $("tierName").textContent = label;
    $("tierCond").classList.toggle("is-visible", conditional);
    $("tierNote").textContent = note;
    $("tierNote").classList.toggle("is-visible", !!note);
  }
  function tierNote(r) {
    const text = c => c.conditions.join("・") + "なら" + c.label;
    if (r.status === "no_rule") return "このグレードにはTierの設定がありません";
    if (r.status === "excluded") return "入力した内容が条件に合いません（" + r.excluded.map(text).join("、") + "）";
    if (r.status !== "conditional") return "";
    const last = r.candidates[r.candidates.length - 1];
    const rest = last.conditions.length ? "Tier対象外" : last.label;
    return r.candidates.filter(c => c.conditions.length).map(text).join("、") + "、それ以外は" + rest;
  }

  /* ---------- モーダル ---------- */
  const cm = $("cm"), cmTitle = $("cmTitle"), cmSearch = $("cmSearch"), cmChips = $("cmChips"), cmList = $("cmList");
  const TITLES = { maker: "メーカーを選択", model: "車種を選択", grade: "グレードを選択", type: "型式から車輌を探す", year: "年式を選択" };
  const PLACEHOLDER = { maker: "例) トヨタ", model: "例) スカイライン", grade: "例) タイプR　／　E90", type: "例) JZA80　／　R32　／　EK9", year: "例) 1996　／　平成8　／　S57" };
  const VEHICLE_FLOW = ["maker", "model", "grade"];
  // data: 現在のステップの全候補 / typeHit: 型式検索で選んだ候補（グレードの絞り込みに使う）
  const M = { flow: [], i: 0, query: "", filter: "", composing: false, data: [], loadSeq: 0, typeQuery: "", typeOn: false, typeHit: null, typeResult: null };
  const step = () => M.flow[M.i];
  let opener = null;

  function openModal(kind) {
    opener = document.activeElement;
    M.typeOn = false; M.typeHit = null;
    if (kind === "year") { M.flow = ["year"]; M.i = 0; }
    else if (kind === "type") { M.flow = ["type", "grade"]; M.i = 0; M.typeQuery = typeIn.value.trim(); }
    else {
      M.flow = VEHICLE_FLOW;
      M.i = kind === "grade" && S.model ? 2 : kind !== "maker" && S.maker ? 1 : 0;   // 上位が未選択なら、そこから始める
    }
    cm.classList.add("is-open"); cm.setAttribute("aria-hidden", "false");
    document.body.style.overflow = "hidden";
    renderStep();
  }
  function closeModal() {
    M.loadSeq++;
    cm.classList.remove("is-open"); cm.setAttribute("aria-hidden", "true");
    document.body.style.overflow = "";
    if (opener) opener.focus({ preventScroll: true });
  }
  function renderStep() {
    const s = step();
    M.query = s === "type" ? M.typeQuery : ""; M.filter = "";
    cmSearch.value = M.query;
    cmSearch.placeholder = PLACEHOLDER[s];
    cmTitle.textContent = TITLES[s];
    cm.classList.toggle("has-back", M.i > 0);
    $("cmFoot").style.display = s === "year" ? "flex" : "none";
    $("cmScroll").scrollTop = 0;
    cmList.innerHTML = "";   // 前のステップの一覧を残さない
    load();
    cmSearch.focus({ preventScroll: true });
  }
  async function load() {
    const s = step(), seq = ++M.loadSeq;
    M.data = []; M.typeResult = null;
    cmChips.innerHTML = "";
    const timer = setTimeout(() => { if (seq === M.loadSeq) cmList.innerHTML = '<div class="cm__loading">読み込み中…</div>'; }, 150);
    try {
      let data;
      if (s === "maker") data = MAKERS;
      else if (s === "year") data = YEAR_LIST;
      else if (s === "model") data = await fetchModels(S.maker);
      else if (s === "grade") data = await fetchGrades(S.model);
      else data = await getJson("/types", { q: M.query }, true);
      if (seq !== M.loadSeq) return;
      if (s === "type") { M.typeResult = data; M.data = data.items; } else M.data = data;
      renderChips(); renderList();
    } catch (e) {
      if (seq === M.loadSeq) cmList.innerHTML = '<div class="cm__noresult">読み込みに失敗しました</div><div class="cm__noresult-link" data-act="retry">もう一度読み込む</div>';
    } finally { clearTimeout(timer); }
  }

  /* ---------- 絞り込みチップ ---------- */
  const inTypeHit = g => g.gen === M.typeHit.gen && M.typeHit.keys.includes(typeKey(g.type));
  const unique = list => [...new Set(list)];
  function chipsDef() {
    const s = step();
    if (s === "type") { const names = unique(M.data.map(c => c.model.name)); return names.length > 1 ? names.slice(0, 14).map(n => [n, n]) : []; }
    if (s === "year") return ERA_NAMES.map(e => [e, e]);
    if (s === "maker") return unique(M.data.slice().sort((a, b) => a.country_id - b.country_id).map(m => m.country)).map(c => [c, c]);
    if (s === "model") { const rows = new Set(M.data.map(m => kanaRow(m.name))); return ROW_ORDER.filter(r => rows.has(r)).map(r => [r, r.replace("行", "")]); }
    const gens = unique((M.typeOn ? M.data.filter(inTypeHit) : M.data).map(g => g.gen));
    const chips = gens.length > 1 ? gens.map(g => [g, g]) : [];
    return M.typeHit ? [["__type", "型式 " + M.typeHit.types.slice(0, 2).join("／") + " のみ"]].concat(chips) : chips;
  }
  function renderChips() {
    const country = step() === "maker" ? " cm__chip--country" : "";
    cmChips.innerHTML = chipsDef().map(([key, label]) => {
      const active = key === "__type" ? M.typeOn : M.filter === key;
      return '<div class="cm__chip' + country + (active ? " active" : "") + '" data-k="' + esc(key) + '">' + esc(label) + "</div>";
    }).join("");
  }

  /* ---------- 候補一覧 ---------- */
  function renderList() {
    if (step() === "type") { renderTypeList(); return; }
    const s = step(), q = normalizeForSearch(M.query), f = M.filter;
    const selected = s === "year" ? year : S[s] && S[s].id;
    const exactYear = s === "year" ? parseYear(M.query) : null;
    const items = [];   // g=グループ名 / i=M.data の位置
    M.data.forEach((d, i) => {
      const g = s === "maker" ? d.country : s === "model" ? kanaRow(d.name) : s === "year" ? d.era : d.gen;
      if (f && g !== f) return;
      if (s === "grade" && M.typeOn && !inTypeHit(d)) return;
      if (exactYear !== null ? d.id !== exactYear : !matches(s === "grade" ? d.name + d.type + d.gen : s === "year" ? d.name + d.wareki : d.name, q)) return;
      items.push({ g, i, label: d.name, sub: s === "grade" ? d.type : s === "year" ? d.wareki : "", active: d.id === selected });
    });
    if (!items.length) { cmList.innerHTML = '<div class="cm__noresult">' + (M.query ? "「" + esc(M.query) + "」に一致する結果がありません" : "候補がありません") + "</div>"; return; }
    if (s === "model" && !q) items.sort((a, b) => ROW_ORDER.indexOf(a.g) - ROW_ORDER.indexOf(b.g) || a.i - b.i);

    const itemHtml = it => '<div class="cm__item' + (it.active ? " active" : "") + '" tabindex="0" role="button" data-i="' + it.i + '">' + esc(it.label) + (it.sub ? "<small>（" + esc(it.sub) + "）</small>" : "") + "</div>";
    const grid = "cm__grid" + (s === "grade" ? " cm__grid--wide" : "");
    cmList.innerHTML = q
      ? '<div class="' + grid + '" style="padding-top:0">' + items.map(itemHtml).join("") + "</div>"
      : groupsHtml(items, it => it.g, itemHtml, grid);
  }
  function groupsHtml(items, groupOf, itemHtml, grid) {
    const groups = new Map();
    items.forEach(it => { const g = groupOf(it); if (!groups.has(g)) groups.set(g, []); groups.get(g).push(it); });
    return '<div class="cm__groups">' + [...groups].map(([name, list]) =>
      '<div><div class="cm__gtitle">' + esc(name) + '</div><div class="' + grid + '">' + list.map(itemHtml).join("") + "</div></div>").join("") + "</div>";
  }
  function renderTypeList() {
    const r = M.typeResult;
    if (!r) return;
    if (r.mode === "short") { cmList.innerHTML = '<div class="cm__loading">型式を2文字以上入力してください</div>'; return; }
    if (r.mode === "none") {
      cmList.innerHTML = '<div class="cm__noresult">「' + esc(M.query) + '」に一致する型式がありません</div><div class="cm__noresult-link" data-act="maker">メーカーから探す</div>';
      return;
    }
    const notes = [];
    if (r.mode === "prefix") notes.push("完全一致がないため、前方一致の候補を表示しています。");
    if (r.mode === "partial") notes.push("完全一致がないため、入力を含む型式の候補を表示しています。");
    if (r.capped) notes.push("候補が多いため先頭" + r.items.length + "件のみ表示しています。入力を増やして絞り込んでください。");
    const list = M.data.map((c, i) => ({ c, i })).filter(x => !M.filter || x.c.model.name === M.filter);
    cmList.innerHTML = notes.map(n => '<div class="cm__tnote">' + n + "</div>").join("") + groupsHtml(list, x => x.c.maker.name, x =>
      '<div class="cm__item" tabindex="0" role="button" data-i="' + x.i + '">' + esc(x.c.model.name) + "<small>（" +
      esc(x.c.gen + "・" + x.c.types.slice(0, 3).join("／") + (x.c.types.length > 3 ? " ほか" : "") + "・" + x.c.grade_count + "グレード") + "）</small></div>", "cm__grid cm__grid--wide");
  }

  /* ---------- 選択 ---------- */
  async function selectType(hit) {
    const seq = ++M.loadSeq;
    let grades;
    try { grades = await fetchGrades(hit.model); }
    catch (e) { if (seq === M.loadSeq) load(); return; }
    if (seq !== M.loadSeq) return;
    M.typeHit = hit; M.typeOn = true;
    const list = grades.filter(inTypeHit);
    S.maker = MAKERS.find(m => m.id === hit.maker.id) || hit.maker;
    S.model = hit.model;
    S.grade = list.length === 1 ? list[0] : null;   // 1つに決まればグレードまで自動入力
    applyState(true);
    if (S.grade) closeModal(); else { M.i++; renderStep(); }
  }
  function selectItem(i) {
    const s = step(), item = M.data[i];
    if (!item) return;
    if (s === "type") { selectType(item); return; }
    if (s === "year") { setYear(item.id); closeModal(); return; }
    if (!S[s] || S[s].id !== item.id) VEHICLE_FLOW.slice(VEHICLE_FLOW.indexOf(s) + 1).forEach(k => { S[k] = null; });
    S[s] = item;
    applyState(!!M.typeHit);
    if (M.i >= M.flow.length - 1) closeModal(); else { M.i++; renderStep(); }
  }

  /* ---------- モーダルの操作 ---------- */
  function onListAction(target) {
    const act = target.closest("[data-act]");
    if (act) {
      if (act.dataset.act === "retry") load();
      else { M.flow = VEHICLE_FLOW; M.i = 0; M.typeOn = false; M.typeHit = null; renderStep(); }
      return;
    }
    const item = target.closest(".cm__item");
    if (item) selectItem(+item.dataset.i);
  }
  cmList.addEventListener("click", e => onListAction(e.target));
  cmList.addEventListener("keydown", e => { if (e.key === "Enter" || e.key === " ") { e.preventDefault(); onListAction(e.target); } });
  cmChips.addEventListener("click", e => {
    const chip = e.target.closest(".cm__chip"); if (!chip) return;
    if (chip.dataset.k === "__type") { M.typeOn = !M.typeOn; M.filter = ""; }
    else M.filter = M.filter === chip.dataset.k ? "" : chip.dataset.k;
    renderChips(); renderList();
  });

  let searchTimer = null;
  function onQuery(immediate) {
    M.query = cmSearch.value;
    if (step() !== "type") { if (M.data.length) renderList(); return; }
    M.typeQuery = M.query; M.filter = ""; M.typeResult = null;
    M.loadSeq++;   // 入力中は、前の検索結果を反映しない
    clearTimeout(searchTimer);
    if (immediate) load(); else searchTimer = setTimeout(() => { if (step() === "type" && cm.classList.contains("is-open")) load(); }, 200);
  }
  cmSearch.addEventListener("compositionstart", () => { M.composing = true; });
  cmSearch.addEventListener("compositionend", () => { M.composing = false; onQuery(); });
  cmSearch.addEventListener("input", () => { if (!M.composing) onQuery(); });
  cmSearch.addEventListener("keydown", e => {   // 型式検索で候補が1つなら、Enterで選択
    if (e.key !== "Enter" || M.composing || e.isComposing || step() !== "type") return;
    const items = cmList.querySelectorAll(".cm__item");
    if (M.typeResult && items.length === 1) items[0].click();
  });
  $("cmBack").addEventListener("click", () => { if (M.i > 0) { M.i--; renderStep(); } });
  const selectYearUnknown = () => { setYear(YEAR_UNKNOWN); closeModal(); };
  $("cmUnknown").addEventListener("click", selectYearUnknown);
  $("cmUnknown").addEventListener("keydown", e => { if (e.key === "Enter" || e.key === " ") { e.preventDefault(); selectYearUnknown(); } });
  $("cmClose").addEventListener("click", closeModal);
  document.addEventListener("keydown", e => { if (e.key === "Escape" && cm.classList.contains("is-open")) closeModal(); });

  /* ---------- 入力欄の操作 ---------- */
  document.querySelectorAll(".pick").forEach(box => {
    const kind = box.dataset.pick;
    box.addEventListener("click", e => {
      if (!e.target.classList.contains("pick__clear")) { openModal(kind); return; }
      if (kind === "year") { setYear(null); return; }
      VEHICLE_FLOW.slice(VEHICLE_FLOW.indexOf(kind)).forEach(k => { S[k] = null; });   // ×でクリア（下位の項目も解除）
      applyState();
    });
    box.addEventListener("keydown", e => { if (e.key === "Enter" || e.key === " ") { e.preventDefault(); openModal(kind); } });
  });
  $("typeSearchBtn").addEventListener("click", () => openModal("type"));
  typeIn.addEventListener("input", refreshTypeHint);
  typeIn.addEventListener("keydown", e => { if (e.key === "Enter" && !e.isComposing) { e.preventDefault(); openModal("type"); } });
  [trans, hand].forEach(el => el.addEventListener("change", updateTier));

  // 走行距離：全角数字は半角にし、数字以外は取り除く。入力が止まってから判定する
  let mileageComposing = false, mileageTimer = null;
  function onMileage() {
    const v = mileageIn.value.normalize("NFKC").replace(/[^0-9]/g, "");
    if (v !== mileageIn.value) mileageIn.value = v;
    clearTimeout(mileageTimer);
    mileageTimer = setTimeout(updateTier, 250);
  }
  mileageIn.addEventListener("compositionstart", () => { mileageComposing = true; });
  mileageIn.addEventListener("compositionend", () => { mileageComposing = false; onMileage(); });
  mileageIn.addEventListener("input", () => { if (!mileageComposing) onMileage(); });

  /* ---------- 一覧ページの「判定する」から開いたとき、その車輌を選んだ状態にする ---------- */
  if (INITIAL) {
    S.maker = MAKERS.find(m => m.id === INITIAL.maker_id) || null;
    if (S.maker) { S.model = INITIAL.model; S.grade = INITIAL.grade; applyState(true); }
  }
})();
