const $ = s => document.querySelector(s);
const $$ = s => [...document.querySelectorAll(s)];
const state = {
    stations: [],
    products: [],
    members: [],
    tiers: [],
    dashboard: null,
    timers: null
};
const localDate = (d = new Date()) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
const rupiah = n => new Intl.NumberFormat("id-ID", {
    style: "currency",
    currency: "IDR",
    maximumFractionDigits: 0
}).format(Number(n || 0));
const formatInteger = n => new Intl.NumberFormat("id-ID", {
    maximumFractionDigits: 0
}).format(Number(n || 0));
const parseMoney = value => Number(String(value ?? "").replace(/[^0-9]/g, "") || 0);
function bindMoneyInputs(root = document) { root.querySelectorAll("input[data-money]").forEach(input => { if (input.dataset.moneyBound)
    return; input.dataset.moneyBound = "1"; input.inputMode = "numeric"; input.addEventListener("input", () => { const digits = input.value.replace(/[^0-9]/g, ""); input.value = digits ? formatInteger(digits) : ""; }); input.addEventListener("blur", () => { if (input.value)
    input.value = formatInteger(parseMoney(input.value)); }); }); }
const esc = s => String(s ?? "").replace(/[&<>"']/g, c => ({
    "&": "&amp;",
    "<": "&lt;",
    ">": "&gt;",
    "\"": "&quot;",
    "'": "&#39;"
}[c]));
const fmtDate = d => new Intl.DateTimeFormat("id-ID", {
    day: "2-digit",
    month: "short"
}).format(new Date(d));
async function api(action, data = null, params = "") {
    const opt = data === null ? {} : {
        method: "POST",
        headers: {
            "Content-Type": "application/json"
        },
        body: JSON.stringify(data)
    };
    const res = await fetch(`api.php?action=${action}${params}`, opt);
    const raw = await res.text();
    let out;
    try {
        out = JSON.parse(raw);
    }
    catch {
        throw new Error(`Respons server bukan JSON. Periksa error PHP/database: ${raw.slice(0, 180)}`);
    }
    if (!res.ok || out.error)
        throw new Error(out.error || "Permintaan gagal");
    return out;
}
function toast(message) { const t = $("#toast"); t.textContent = message; t.classList.add("show"); clearTimeout(toast.timer); toast.timer = setTimeout(() => t.classList.remove("show"), 3000); }
function showView(name) { $$(".view").forEach(v => v.classList.toggle("active", v.id === `view-${name}`)); $$(".nav-item").forEach(v => v.classList.toggle("active", v.dataset.view === name)); const titles = {
    dashboard: "Dashboard",
    billing: "Rental berjalan",
    stations: "Unit PlayStation",
    products: "Snack & minuman",
    members: "Member",
    history: "Riwayat penyewaan",
    reports: "Laporan keuangan",
    cashiers: "Pengguna kasir"
}; $("#page-title").textContent = titles[name] || "Dashboard"; if (name === "reports")
    loadReport(); if (name === "products")
    renderProducts(); if (name === "stations")
    renderStations(); if (name === "billing")
    renderBilling(); if (name === "members")
    renderMembers(); if (name === "history")
    loadHistory(); if (name === "cashiers")
    loadCashiers(); }
function openModal(title, html) { $("#modal-title").textContent = title; $("#modal-body").innerHTML = html; $("#modal-backdrop").hidden = false; bindMoneyInputs($("#modal-body")); }
function closeModal() { $("#modal-backdrop").hidden = true; $("#modal-body").innerHTML = ""; }
function startForm(defaultPs = "") {
    const options = state.stations.map(s => `<option value="${s.ps_id}" ${String(s.ps_id) === String(defaultPs) ? "selected" : ""} ${s.status !== "available" ? "disabled" : ""}>${esc(s.ps_name)} — ${s.status === "available" ? "Tersedia" : s.status === "rented" ? "Sedang dipakai" : "Perawatan"} (${rupiah(s.hourly_rate)}/jam)</option>`).join("");
    openModal("Mulai rental", `<form class="modal-form" id="start-form"><label class="form-field customer-autocomplete-field">Nama pelanggan<input id="rental-customer-name" name="customer_name" autocomplete="off" required maxlength="100" placeholder="Ketik nama pelanggan"><div id="member-suggestions" class="member-suggestions" hidden></div></label><div id="member-discount-preview" class="member-discount-preview form-hint">Ketik nama pelanggan untuk mencari member.</div><label class="form-field">Unit PlayStation<select name="ps_id" required><option value="">Pilih unit</option>${options}</select></label><div class="duration-fields"><label class="form-field">Jam<input type="number" name="hours" min="0" max="24" value="3" required></label><label class="form-field">Menit<input type="number" name="minutes" min="0" max="59" step="1" value="0" required></label></div><p class="form-hint">Contoh: 0 jam 30 menit. Diskon member diterapkan pada biaya rental.</p><button class="button primary" type="submit">Mulai rental</button></form>`);
    const nameInput = $("#rental-customer-name"), preview = $("#member-discount-preview"), suggestions = $("#member-suggestions");
    function matchingMembers() { const q = nameInput.value.trim().toLocaleLowerCase("id-ID"); return q.length ? state.members.filter(m => String(m.member_name).toLocaleLowerCase("id-ID").includes(q)).slice(0, 7) : []; }
    function showMember() { const value = nameInput.value.trim().toLocaleLowerCase("id-ID"); const m = state.members.find(x => String(x.member_name).trim().toLocaleLowerCase("id-ID") === value); preview.innerHTML = m ? `<strong>✓ Member terdaftar</strong> · Diskon <strong>${Number(m.discount_percent)}%</strong>` : "Bukan member / nama belum cocok \u00B7 Diskon 0%"; preview.classList.toggle("member-found", !!m); }
    function showSuggestions() { const matches = matchingMembers(); if (!matches.length) {
        suggestions.hidden = true;
        suggestions.innerHTML = "";
        return;
    } suggestions.innerHTML = matches.map(m => `<button type="button" class="member-suggestion" data-member-name="${esc(m.member_name)}"><span>${esc(m.member_name)}</span><small>Member · Diskon ${Number(m.discount_percent)}%</small></button>`).join(""); suggestions.hidden = false; suggestions.querySelectorAll("[data-member-name]").forEach(b => b.addEventListener("mousedown", e => { e.preventDefault(); nameInput.value = b.dataset.memberName; suggestions.hidden = true; showMember(); nameInput.focus(); })); }
    nameInput.addEventListener("input", () => { showMember(); showSuggestions(); });
    nameInput.addEventListener("focus", showSuggestions);
    nameInput.addEventListener("blur", () => setTimeout(() => { suggestions.hidden = true; }, 120));
    $("#start-form").addEventListener("submit", async (e) => { e.preventDefault(); if ("Notification" in window && Notification.permission === "default") Notification.requestPermission(); const f = new FormData(e.currentTarget); try {
        const out = await api("start", {
            customer_name: f.get("customer_name"),
            ps_id: Number(f.get("ps_id")),
            hours: Number(f.get("hours")),
            minutes: Number(f.get("minutes"))
        });
        closeModal();
        toast(out.is_member ? `Member terdeteksi: diskon ${out.discount_percent}% · rental ${rupiah(out.rental_fee)}` : "Rental berhasil dimulai");
        await refresh();
        showView("billing");
    }
    catch (err) {
        toast(err.message);
    } });
}
async function loadCashiers() { try {
    const d = await api("users");
    $("#cashier-table").innerHTML = d.rows.map(u => `<tr><td><strong>${esc(u.username)}</strong></td><td>${u.user_id}</td></tr>`).join("") || "<tr><td colspan=\"2\">Belum ada pengguna.</td></tr>";
}
catch (e) {
    toast(e.message);
} }
function cashierForm() { openModal("Tambah pengguna kasir", `<form class="modal-form" id="cashier-form"><label class="form-field">Username<input name="username" required minlength="3" maxlength="50" pattern="[A-Za-z0-9_.-]+" placeholder="contoh: kasir02"></label><label class="form-field">Password<input type="password" name="password" required minlength="6" autocomplete="new-password"></label><p class="form-hint">Password disimpan sebagai hash, bukan teks biasa. Minimal 6 karakter.</p><button class="button primary" type="submit">Buat akun kasir</button></form>`); $("#cashier-form").addEventListener("submit", async (e) => { e.preventDefault(); const f = new FormData(e.currentTarget); try {
    await api("create_user", {
        username: f.get("username"),
        password: f.get("password")
    });
    closeModal();
    await loadCashiers();
    toast("Akun kasir berhasil dibuat");
}
catch (err) {
    toast(err.message);
} }); }
function chart(el, data, monthly = false) {
    const target = $(el);
    if (!data || !data.length) {
        target.innerHTML = "<div class=\"empty-state\" style=\"width:100%\">Belum ada data pendapatan untuk ditampilkan.</div>";
        return;
    }
    const rows = data.map(x => ({
        ...x,
        total: Number(x.total || 0)
    }));
    if (monthly) {
        const max = Math.max(...rows.map(x => x.total), 1);
        target.innerHTML = `<div class="horizontal-bars">${rows.map(x => { const label = new Date(x.label + "-02T00:00:00").toLocaleDateString("id-ID", {
            month: "long",
            year: "numeric"
        }); return `<div class="hbar-row"><span class="hbar-label">${esc(label)}</span><div class="hbar-track"><div class="hbar-fill" style="width:${Math.max(0, x.total / max * 100)}%"></div></div><span class="hbar-value">${compactMoney(x.total)}</span></div>`; }).join("")}</div>`;
        return;
    }
    const w = Math.max(300, target.clientWidth || 620), h = 250, L = 48, R = 16, T = 18, B = 34, iw = w - L - R, ih = h - T - B, max = Math.max(...rows.map(x => x.total), 1), step = Math.max(1, Math.ceil(max / 4));
    const X = i => L + (rows.length < 2 ? iw / 2 : iw * i / (rows.length - 1)), Y = v => T + ih - ih * v / max;
    const ticks = [];
    for (let v = 0; v <= max + step * 0.01; v += step)
        ticks.push(v);
    if (ticks[ticks.length - 1] < max)
        ticks.push(max);
    let svg = `<svg class="income-line" viewBox="0 0 ${w} ${h}" role="img" aria-label="Grafik pendapatan rental harian">`;
    ticks.forEach(v => { svg += `<line x1="${L}" y1="${Y(v)}" x2="${w - R}" y2="${Y(v)}" class="chart-gridline"/><text x="${L - 8}" y="${Y(v) + 4}" text-anchor="end" class="chart-axis-label">${esc(compactMoney(v))}</text>`; });
    const pts = rows.map((x, i) => `${X(i)},${Y(x.total)}`).join(" ");
    svg += `<polyline points="${pts}" class="chart-line"/>`;
    rows.forEach((x, i) => { const label = new Date(x.label + "T00:00:00").toLocaleDateString("id-ID", {
        weekday: "short"
    }); svg += `<circle cx="${X(i)}" cy="${Y(x.total)}" r="4" class="chart-point"><title>${esc(x.label)}: ${esc(rupiah(x.total))}</title></circle><text x="${X(i)}" y="${h - 9}" text-anchor="middle" class="chart-axis-label">${esc(label)}</text>`; });
    svg += "</svg>";
    target.innerHTML = svg;
}
function compactMoney(n) { n = Number(n); return n >= 1000000 ? "Rp" + (n / 1000000).toFixed(1) + "jt" : n >= 1000 ? "Rp" + Math.round(n / 1000) + "rb" : "Rp" + n; }
function renderStations() { const a = state.stations; $("#station-grid").innerHTML = a.map(s => `<div class="station-tile ${s.status === "rented" ? "rented" : ""}"><div class="station-name">${esc(s.ps_name)}</div><div class="station-status">${s.status === "available" ? "\u25CF Tersedia" : s.status === "rented" ? "\u25CF Sedang dipakai" : "\u25CF Perawatan"}</div><div class="station-rate">${rupiah(s.hourly_rate)} / jam</div>${s.status === "available" ? `<button class="station-action" data-start-ps="${s.ps_id}">Mulai sesi →</button>` : ""}</div>`).join("") || "<div class=\"empty-state\">Belum ada unit PlayStation.</div>"; $("#station-table").innerHTML = a.map(s => `<tr><td><strong>${esc(s.ps_name)}</strong></td><td>${rupiah(s.hourly_rate)}</td><td><span class="status-pill ${s.status === "rented" ? "busy" : ""}">${s.status === "available" ? "Tersedia" : s.status === "rented" ? "Sedang dipakai" : "Perawatan"}</span></td><td><button class="text-button" data-edit-station="${s.ps_id}">Edit nama & tarif</button> ${s.status === "available" ? `<button class="text-button" data-start-ps="${s.ps_id}">Mulai sesi</button>` : ""}</td></tr>`).join(""); $$("[data-start-ps]").forEach(b => b.addEventListener("click", () => startForm(b.dataset.startPs))); $$("[data-edit-station]").forEach(b => b.addEventListener("click", () => stationForm(Number(b.dataset.editStation)))); }
function addStationForm() { openModal("Tambah PlayStation", `<form class="modal-form" id="add-station-form"><label class="form-field">Nama unit<input name="ps_name" maxlength="30" required placeholder="Contoh: PS4 Pro"></label><label class="form-field">Tarif per jam (Rp)<input type="text" inputmode="numeric" data-money name="hourly_rate" placeholder="Contoh: 10.000" required></label><p class="form-hint">Unit baru otomatis ditambahkan dengan status tersedia. Data disimpan pada tabel playstations yang sudah ada.</p><button class="button primary" type="submit">Simpan PlayStation</button></form>`); $("#add-station-form").addEventListener("submit", async (e) => { e.preventDefault(); const f = new FormData(e.currentTarget); try {
    await api("add_station", {
        ps_name: f.get("ps_name").trim(),
        hourly_rate: parseMoney(f.get("hourly_rate"))
    });
    closeModal();
    await refresh();
    showView("stations");
    toast("PlayStation berhasil ditambahkan");
}
catch (err) {
    toast(err.message);
} }); }
function stationForm(id) { const s = state.stations.find(x => Number(x.ps_id) === id); if (!s)
    return; openModal("Edit unit PlayStation", `<form class="modal-form" id="station-form"><label class="form-field">Nama unit<input name="ps_name" maxlength="30" required value="${esc(s.ps_name)}"></label><label class="form-field">Tarif per jam (Rp)<input type="text" inputmode="numeric" data-money name="hourly_rate" value="${formatInteger(s.hourly_rate)}" required></label><button class="button primary" type="submit">Simpan perubahan</button></form>`); $("#station-form").addEventListener("submit", async (e) => { e.preventDefault(); const f = new FormData(e.currentTarget); try {
    await api("update_station", {
        ps_id: id,
        ps_name: f.get("ps_name"),
        hourly_rate: parseMoney(f.get("hourly_rate"))
    });
    closeModal();
    await refresh();
    toast("Unit berhasil diperbarui");
}
catch (err) {
    toast(err.message);
} }); }
function timerText(start, hours) { const elapsed = Math.floor((Date.now() - new Date(start.replace(" ", "T")).getTime()) / 1000); const remaining = Math.floor(Number(hours || 0) * 3600) - elapsed; const secs = Math.abs(remaining); const h = Math.floor(secs / 3600), m = Math.floor(secs % 3600 / 60), s = secs % 60; return (remaining < 0 ? "+" : "") + [h, m, s].map(n => String(n).padStart(2, "0")).join(":"); }
function renderActiveCard(r, compact = false) { const snack = Number(r.snack_total || 0), total = Number(r.rental_fee || 0) + snack; return `<article class="billing-card"><div class="billing-card-top"><div><h3>${esc(r.customer_name)}</h3><p>${esc(r.ps_name)} · Mulai ${esc(r.start_time)}</p></div><span class="status-pill busy">Berjalan</span></div><div class="timer${sisaDetik(r.start_time, Number(r.planned_minutes || Math.round(Number(r.planned_hours) * 60)) / 60) <= 0 ? " overtime" : ""}" data-rental="${esc(r.rental_id)}" data-ps="${esc(r.ps_name)}" data-timer="${esc(r.start_time)}" data-hours="${esc(Number(r.planned_minutes || Math.round(Number(r.planned_hours) * 60)) / 60)}">${timerText(r.start_time, Number(r.planned_minutes || Math.round(Number(r.planned_hours) * 60)) / 60)}</div><div class="billing-info"><div><span>Tarif sesi</span><strong>${rupiah(r.rental_fee)}</strong></div><div><span>Pesanan snack</span><strong>${rupiah(snack)}</strong></div><div><span>Total sementara</span><strong>${rupiah(total)}</strong></div><div><span>Durasi rencana</span><strong>${Math.floor(Number(r.planned_minutes || r.planned_hours * 60) / 60)} jam ${Number(r.planned_minutes || r.planned_hours * 60) % 60} menit</strong></div>${Number(r.discount_percent) > 0 ? `<div><span>Diskon member (${r.discount_percent}%)</span><strong>− ${rupiah(r.discount_amount)}</strong></div>` : ""}</div><div class="billing-actions"><button class="button secondary" data-snack="${r.rental_id}">＋ Tambah snack</button><button class="button primary" data-finish="${r.rental_id}">Selesaikan & bayar</button></div></article>`; }
function renderBilling() { const rows = state.dashboard?.active || []; $("#active-list").innerHTML = rows.length ? `<div class="billing-cards">${rows.map(r => renderActiveCard(r)).join("")}</div>` : "<div class=\"panel\"><div class=\"empty-state\"><strong>Tidak ada rental yang berjalan</strong>Mulai sesi baru ketika pelanggan siap bermain.<br><br><button class=\"button primary\" id=\"empty-start\">\uFF0B Mulai sesi</button></div></div>"; const preview = rows.slice(0, 2); $("#active-preview").innerHTML = preview.length ? `<div class="billing-cards" style="padding:0 16px 16px">${preview.map(r => renderActiveCard(r, true)).join("")}</div>` : "<div class=\"empty-state\"><strong>Belum ada sesi aktif</strong>Sesi baru akan muncul di sini.</div>"; $("#nav-active-count").textContent = rows.length; $$("[data-snack]").forEach(b => b.addEventListener("click", () => snackForm(Number(b.dataset.snack)))); $$("[data-finish]").forEach(b => b.addEventListener("click", () => finishForm(Number(b.dataset.finish)))); $("#empty-start")?.addEventListener("click", () => startForm()); }
function renderProducts() { const p = state.products; $("#product-table").innerHTML = p.map(x => `<tr><td><strong>${esc(x.product_name)}</strong></td><td>${rupiah(x.selling_price)}</td><td>${x.stock}</td><td><span class="status-pill">Aktif</span></td><td><button class="text-button" data-edit-product="${x.product_id}">Edit produk / stok</button></td></tr>`).join("") || "<tr><td colspan=\"5\">Belum ada produk.</td></tr>"; $$("[data-edit-product]").forEach(b => b.addEventListener("click", () => productForm(Number(b.dataset.editProduct)))); }
function productForm(id = null) { const p = id ? state.products.find(x => Number(x.product_id) === id) : null; openModal(p ? "Edit produk & stok" : "Tambah produk", `<form class="modal-form" id="product-form"><label class="form-field">Nama produk<input name="product_name" required placeholder="Contoh: Roti bakar" value="${p ? esc(p.product_name) : ""}"></label><label class="form-field">Harga jual (Rp)<input type="text" inputmode="numeric" data-money name="selling_price" placeholder="Contoh: 2.000" value="${p ? formatInteger(p.selling_price) : ""}" required></label><label class="form-field">Stok tersedia<input type="number" name="stock" min="0" value="${p ? Number(p.stock) : 0}" required></label><p class="form-hint">Stok akan otomatis berkurang ketika pesanan ditambahkan ke billing.</p><button class="button primary" type="submit">Simpan produk</button></form>`); $("#product-form").addEventListener("submit", async (e) => { e.preventDefault(); const f = new FormData(e.currentTarget); try {
    const payload = {
        product_name: f.get("product_name"),
        selling_price: parseMoney(f.get("selling_price")),
        stock: Number(f.get("stock"))
    };
    await api(p ? "update_product" : "add_product", p ? {
        ...payload,
        product_id: id
    } : payload);
    closeModal();
    await refresh();
    showView("products");
    toast("Produk dan stok disimpan");
}
catch (err) {
    toast(err.message);
} }); }
function snackForm(rid) { openModal("Tambah pesanan snack", `<form class="modal-form" id="snack-form"><label class="form-field">Produk<select name="product_id" required>${state.products.map(p => `<option value="${p.product_id}" ${Number(p.stock) < 1 ? "disabled" : ""}>${esc(p.product_name)} — ${rupiah(p.selling_price)} (stok ${p.stock})</option>`).join("")}</select></label><label class="form-field">Jumlah<input type="number" name="quantity" min="1" max="99" value="1" required></label><p class="form-hint">Pesanan akan langsung ditambahkan ke total rental yang masih berjalan.</p><button class="button primary" type="submit">Tambahkan ke rental</button></form>`); $("#snack-form").addEventListener("submit", async (e) => { e.preventDefault(); const f = new FormData(e.currentTarget); try {
    await api("add_snack", {
        rental_id: rid,
        product_id: Number(f.get("product_id")),
        quantity: Number(f.get("quantity"))
    });
    closeModal();
    toast("Snack ditambahkan ke rental");
    await refresh();
}
catch (err) {
    toast(err.message);
} }); }
function finishForm(rid) { const r = state.dashboard.active.find(x => Number(x.rental_id) === rid); if (!r)
    return; const total = Number(r.rental_fee) + Number(r.snack_total || 0), paid = Number(r.paid || 0), remaining = Math.max(0, total - paid); openModal("Selesaikan rental", `<form class="modal-form" id="finish-form"><div class="billing-info"><div><span>Pelanggan</span><strong>${esc(r.customer_name)}</strong></div><div><span>Unit</span><strong>${esc(r.ps_name)}</strong></div><div><span>Biaya rental + snack</span><strong>${rupiah(total)}</strong></div><div><span>Pembayaran tercatat</span><strong>${rupiah(paid)}</strong></div></div><label class="form-field">Pembayaran diterima sekarang<input type="text" inputmode="numeric" data-money name="received" value="${formatInteger(remaining)}" required></label><p class="form-hint">Jika pelanggan sudah membayar uang muka, catat dahulu melalui pembayaran. Jumlah yang diterima sekarang boleh 0.</p><button class="button primary" type="submit">Selesaikan sesi</button></form>`); $("#finish-form").addEventListener("submit", async (e) => { e.preventDefault(); const f = new FormData(e.currentTarget); try {
    const out = await api("finish", {
        rental_id: rid,
        received: parseMoney(f.get("received"))
    });
    closeModal();
    toast(`Sesi selesai. Total ${rupiah(out.total)} · sisa ${rupiah(out.remaining)}`);
    await refresh();
}
catch (err) {
    toast(err.message);
} }); }
function renderMembers() { const rows = state.members || []; $("#member-table").innerHTML = rows.map(m => `<tr><td><strong>${esc(m.member_name)}</strong></td><td>${esc(m.phone || "\u2014")}</td><td><span class="status-pill">${esc(m.tier_name)}</span></td><td><strong>${Number(m.discount_percent)}%</strong></td><td><span class="status-pill">Aktif</span></td><td><button class="button secondary small" data-edit-member="${m.member_id}">Ubah tier</button></td></tr>`).join("") || "<tr><td colspan=\"6\">Belum ada member.</td></tr>"; $$("[data-edit-member]").forEach(b => b.addEventListener("click", () => editMemberTier(Number(b.dataset.editMember)))); }
function tierOptions(selected = "") { const tiers = state.tiers || []; const pick = String(selected || tiers[0]?.tier_code || "").toUpperCase(); return tiers.map(t => `<option value="${esc(t.tier_code)}" ${String(t.tier_code).toUpperCase() === pick ? "selected" : ""}>${esc(t.tier_name)} — Diskon ${Number(t.discount_percent)}%</option>`).join(""); }
function memberForm() { openModal("Tambah member", `<form class="modal-form" id="member-form"><label class="form-field">Nama member<input name="member_name" required maxlength="100"></label><label class="form-field">Nomor telepon (opsional)<input name="phone" maxlength="30"></label><label class="form-field">Tier member<select name="tier_code" required>${tierOptions()}</select></label><p class="form-hint">Tier dipilih manual oleh admin. Diskon mengikuti tier yang dipilih.</p><button class="button primary" type="submit">Simpan member</button></form>`); $("#member-form").addEventListener("submit", async (e) => { e.preventDefault(); const f = new FormData(e.currentTarget); try {
    await api("add_member", {
        member_name: f.get("member_name"),
        phone: f.get("phone"),
        tier_code: f.get("tier_code")
    });
    closeModal();
    await refresh();
    showView("members");
    toast("Member berhasil ditambahkan");
}
catch (err) {
    toast(err.message);
} }); }
function editMemberTier(id) { const m = state.members.find(x => Number(x.member_id) === id); if (!m)
    return; openModal("Ubah tier member", `<form class="modal-form" id="edit-member-form"><p><strong>${esc(m.member_name)}</strong></p><label class="form-field">Pilih tier<select name="tier_code">${tierOptions(m.tier_code)}</select></label><button class="button primary" type="submit">Simpan perubahan</button></form>`); $("#edit-member-form").addEventListener("submit", async (e) => { e.preventDefault(); const f = new FormData(e.currentTarget); try {
    await api("update_member_tier", {
        member_id: id,
        tier_code: f.get("tier_code")
    });
    closeModal();
    await refresh();
    showView("members");
    toast("Tier member berhasil diperbarui");
}
catch (err) {
    toast(err.message);
} }); }
async function loadHistory() { const from = $("#history-from").value || localDate(new Date(new Date().getFullYear(), new Date().getMonth(), 1)), to = $("#history-to").value || localDate(); try {
    const out = await api("history", null, `&from=${from}&to=${to}`);
    $("#history-table").innerHTML = out.rows.length ? out.rows.map(r => { const total = Number(r.rental_fee) + Number(r.snack_total); const mins = Number(r.planned_minutes || 0); return `<tr><td>${esc(r.end_time || "")}</td><td>${esc(r.customer_name)}${r.member_name ? `<small class="table-subtext">Member: ${esc(r.member_name)}</small>` : ""}</td><td>${esc(r.ps_name)}</td><td>${Math.floor(mins / 60)} jam ${mins % 60} menit</td><td>${Number(r.discount_percent) > 0 ? `${r.discount_percent}% (−${rupiah(r.discount_amount)})` : "\u2014"}</td><td>${rupiah(r.rental_fee)}</td><td>${rupiah(r.snack_total)}</td><td><strong>${rupiah(total)}</strong></td></tr>`; }).join("") : "<tr><td colspan=\"8\">Belum ada riwayat pada rentang tanggal ini.</td></tr>";
}
catch (err) {
    toast(err.message);
} }
function expenseForm() { openModal("Catat biaya operasional", `<form class="modal-form" id="expense-form"><label class="form-field">Tanggal<input type="date" name="expense_date" value="${localDate()}" required></label><label class="form-field">Keterangan<input name="description" required placeholder="Contoh: Listrik bulanan"></label><label class="form-field">Kategori<select name="category"><option>Operasional</option><option>Perawatan</option><option>Internet</option><option>Perlengkapan</option><option>Lainnya</option></select></label><label class="form-field">Nominal (Rp)<input type="text" inputmode="numeric" data-money name="amount" placeholder="Contoh: 100.000" required></label><button class="button primary" type="submit">Simpan biaya</button></form>`); $("#expense-form").addEventListener("submit", async (e) => { e.preventDefault(); const f = new FormData(e.currentTarget); try {
    await api("add_expense", {
        expense_date: f.get("expense_date"),
        description: f.get("description"),
        category: f.get("category"),
        amount: parseMoney(f.get("amount"))
    });
    closeModal();
    toast("Biaya berhasil dicatat");
    loadReport();
}
catch (err) {
    toast(err.message);
} }); }
async function loadReport() { const from = $("#report-from").value || localDate(new Date(new Date().getFullYear(), new Date().getMonth(), 1)), to = $("#report-to").value || localDate(); try {
    const r = await api("report", null, `&from=${from}&to=${to}`);
    $("#report-output").innerHTML = `<div class="report-metrics"><div class="report-metric"><span>Pendapatan rental</span><strong>${rupiah(r.rental_income)}</strong></div><div class="report-metric"><span>Pendapatan snack</span><strong>${rupiah(r.snack_income)}</strong></div><div class="report-metric"><span>Biaya operasional</span><strong>${rupiah(r.expenses)}</strong></div><div class="report-metric highlight"><span>Laba periode</span><strong>${rupiah(r.net_profit)}</strong></div></div><div class="panel"><div class="panel-heading"><div><h3>Ringkasan periode</h3><p>${esc(r.from)} sampai ${esc(r.to)}</p></div></div><div class="table-wrap"><table><tbody><tr><td>Pendapatan rental</td><td class="money">${rupiah(r.rental_income)}</td></tr><tr><td>Pendapatan snack</td><td class="money">${rupiah(r.snack_income)}</td></tr><tr><td>Total pendapatan</td><td class="money"><strong>${rupiah(r.rental_income + r.snack_income)}</strong></td></tr><tr><td>Biaya operasional</td><td class="money">− ${rupiah(r.expenses)}</td></tr><tr><td><strong>Laba operasional periode</strong></td><td class="money"><strong>${rupiah(r.net_profit)}</strong></td></tr><tr><td>Modal awal (saldo yang dimasukkan)</td><td class="money">${rupiah(r.initial_capital)}</td></tr><tr><td><strong>Modal awal + laba periode (indikatif)</strong></td><td class="money"><strong>${rupiah(r.cash_after_capital)}</strong></td></tr><tr><td>Jumlah sesi selesai</td><td>${r.sessions} sesi</td></tr></tbody></table></div><p class="report-note">Catatan: laba periode = pendapatan rental + penjualan snack − biaya operasional. Modal awal ${rupiah(r.initial_capital)} ditampilkan terpisah dari laba, bukan dianggap sebagai pendapatan. Pemasukan snack dihitung berdasarkan waktu pesanan dicatat.</p></div><div class="panel"><div class="panel-heading"><div><h3>Biaya operasional</h3><p>Catatan biaya dalam rentang tanggal yang dipilih.</p></div></div>${r.expense_rows.length ? `<div class="table-wrap"><table><thead><tr><th>Tanggal</th><th>Keterangan</th><th>Kategori</th><th>Nominal</th></tr></thead><tbody>${r.expense_rows.map(e => `<tr><td>${esc(e.expense_date)}</td><td>${esc(e.description)}</td><td>${esc(e.category)}</td><td>${rupiah(e.amount)}</td></tr>`).join("")}</tbody></table></div>` : "<div class=\"empty-state\">Belum ada biaya untuk rentang tanggal ini.</div>"}</div>`;
}
catch (err) {
    $("#report-output").innerHTML = `<div class="panel empty-state">${esc(err.message)}</div>`;
} }
async function refresh() { try {
    const [d, l] = await Promise.all([api("dashboard"), api("lists")]);
    state.dashboard = d;
    state.stations = l.stations;
    state.products = l.products;
    state.members = l.members || [];
    state.tiers = l.tiers || [];
    $("#metric-active").textContent = d.active.length;
    $("#metric-today").textContent = rupiah(d.today.rental_income);
    $("#metric-month").textContent = rupiah(d.month.rental_income);
    $("#metric-snacks").textContent = rupiah(d.snacks_today);
    $("#metric-today-sessions").textContent = `${d.today.sessions} sesi selesai`;
    $("#metric-month-sessions").textContent = `${d.month.sessions} sesi selesai`;
    chart("#daily-chart", d.daily);
    chart("#monthly-chart", d.monthly, true);
    renderStations();
    renderProducts();
    renderMembers();
    renderBilling();
    if ($("#view-history").classList.contains("active"))
        loadHistory();
    if ($("#view-reports").classList.contains("active"))
        loadReport();
}
catch (err) {
    toast(err.message);
} }
$("#today-label").textContent = new Intl.DateTimeFormat("id-ID", {
    weekday: "short",
    day: "numeric",
    month: "short",
    year: "numeric"
}).format(new Date());
$$(".nav-item").forEach(b => b.addEventListener("click", () => showView(b.dataset.view)));
$$("[data-goto]").forEach(b => b.addEventListener("click", () => showView(b.dataset.goto)));
$("#quick-start").addEventListener("click", () => startForm());
$("#billing-start").addEventListener("click", () => startForm());
$("#add-product-open").addEventListener("click", () => productForm());
$("#add-station-open").addEventListener("click", addStationForm);
$("#add-member-open").addEventListener("click", memberForm);
$("#add-cashier-open").addEventListener("click", cashierForm);
$("#run-history").addEventListener("click", loadHistory);
$("#theme-toggle").addEventListener("click", toggleTheme);
$("#add-expense-open").addEventListener("click", expenseForm);
$("#run-report").addEventListener("click", loadReport);
$("#modal-close").addEventListener("click", closeModal);
$("#modal-backdrop").addEventListener("click", e => { if (e.target === $("#modal-backdrop"))
    closeModal(); });
const now = new Date(), monthStart = new Date(now.getFullYear(), now.getMonth(), 1);
$("#report-from").value = localDate(monthStart);
$("#report-to").value = localDate(now);
$("#history-from").value = localDate(monthStart);
$("#history-to").value = localDate(now);
function toggleTheme() { const dark = document.body.classList.toggle("dark-mode"); localStorage.setItem("rental-theme", dark ? "dark" : "light"); $("#theme-toggle").textContent = dark ? "\u2600 Light mode" : "\u263E Dark mode"; }
if (localStorage.getItem("rental-theme") === "dark") {
    document.body.classList.add("dark-mode");
    $("#theme-toggle").textContent = "\u2600 Light mode";
}
refresh();
// v13: notifikasi "Waktu untuk <unit> habis" satu kali per rental saat durasi rencana habis.
// ID rental yang sudah diberi notifikasi disimpan di localStorage agar tidak muncul ulang setelah refresh.
const sudahDiberitahu = new Set(JSON.parse(localStorage.getItem("rentalin_habis") || "[]"));
function sisaDetik(start, hours) {
    const elapsed = Math.floor((Date.now() - new Date(start.replace(" ", "T")).getTime()) / 1000);
    return Math.floor(Number(hours || 0) * 3600) - elapsed;
}
function beriTahuWaktuHabis(rentalId, psName) {
    if (sudahDiberitahu.has(rentalId)) return;
    sudahDiberitahu.add(rentalId);
    localStorage.setItem("rentalin_habis", JSON.stringify([...sudahDiberitahu]));
    toast(`Waktu untuk ${psName} habis`);
    if ("Notification" in window && Notification.permission === "granted") {
        new Notification("Rentalin", { body: `Waktu untuk ${psName} habis` });
    }
}
setInterval(() => {
    $$("[data-timer]").forEach(el => {
        el.textContent = timerText(el.dataset.timer, el.dataset.hours);
        const habis = sisaDetik(el.dataset.timer, el.dataset.hours) <= 0;
        el.classList.toggle("overtime", habis);
        if (habis) beriTahuWaktuHabis(el.dataset.rental, el.dataset.ps);
    });
}, 1000);
setInterval(refresh, 30000);
