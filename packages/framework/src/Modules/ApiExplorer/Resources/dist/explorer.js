/*! Vue.js | MIT License | https://github.com/vuejs/core/blob/main/LICENSE */
import { A as e, B as t, C as n, D as r, E as i, F as a, G as o, H as s, I as c, K as l, L as u, M as d, N as f, O as p, P as m, R as h, S as g, T as _, U as v, V as y, W as b, _ as ee, a as x, b as S, c as C, d as w, f as T, g as te, i as E, j as ne, k as re, l as ie, m as ae, n as oe, o as D, p as se, r as ce, s as O, t as k, u as le, v as A, w as j, x as ue, y as M, z as de } from "./runtime-core.esm-bundler-BIPDu-bV.js";
// node_modules/@vue/runtime-dom/dist/runtime-dom.esm-bundler.js
var N = void 0, fe = typeof window < "u" && window.trustedTypes;
if (fe) try {
	N = /* @__PURE__ */ fe.createPolicy("vue", { createHTML: (e) => e });
} catch {}
var P = N ? (e) => N.createHTML(e) : (e) => e, pe = "http://www.w3.org/2000/svg", me = "http://www.w3.org/1998/Math/MathML", F = typeof document < "u" ? document : null, he = F && /* @__PURE__ */ F.createElement("template"), ge = {
	insert: (e, t, n) => {
		t.insertBefore(e, n || null);
	},
	remove: (e) => {
		let t = e.parentNode;
		t && t.removeChild(e);
	},
	createElement: (e, t, n, r) => {
		let i = t === "svg" ? F.createElementNS(pe, e) : t === "mathml" ? F.createElementNS(me, e) : n ? F.createElement(e, { is: n }) : F.createElement(e);
		return e === "select" && r && r.multiple != null && i.setAttribute("multiple", r.multiple), i;
	},
	createText: (e) => F.createTextNode(e),
	createComment: (e) => F.createComment(e),
	setText: (e, t) => {
		e.nodeValue = t;
	},
	setElementText: (e, t) => {
		e.textContent = t;
	},
	parentNode: (e) => e.parentNode,
	nextSibling: (e) => e.nextSibling,
	querySelector: (e) => F.querySelector(e),
	setScopeId(e, t) {
		e.setAttribute(t, "");
	},
	insertStaticContent(e, t, n, r, i, a) {
		let o = n ? n.previousSibling : t.lastChild;
		if (i && (i === a || i.nextSibling)) for (; t.insertBefore(i.cloneNode(!0), n), i !== a && (i = i.nextSibling););
		else {
			he.innerHTML = P(r === "svg" ? `<svg>${e}</svg>` : r === "mathml" ? `<math>${e}</math>` : e);
			let i = he.content;
			if (r === "svg" || r === "mathml") {
				let e = i.firstChild;
				for (; e.firstChild;) i.appendChild(e.firstChild);
				i.removeChild(e);
			}
			t.insertBefore(i, n);
		}
		return [o ? o.nextSibling : t.firstChild, n ? n.previousSibling : t.lastChild];
	}
}, _e = /* @__PURE__ */ Symbol("_vtc");
function ve(e, t, n) {
	let r = e[_e];
	r && (t = (t ? [t, ...r] : [...r]).join(" ")), t == null ? e.removeAttribute("class") : n ? e.setAttribute("class", t) : e.className = t;
}
var I = /* @__PURE__ */ Symbol("_vod"), ye = /* @__PURE__ */ Symbol("_vsh"), L = {
	name: "show",
	beforeMount(e, { value: t }, { transition: n }) {
		e[I] = e.style.display === "none" ? "" : e.style.display, n && t ? n.beforeEnter(e) : R(e, t);
	},
	mounted(e, { value: t }, { transition: n }) {
		n && t && n.enter(e);
	},
	updated(e, { value: t, oldValue: n }, { transition: r }) {
		!t != !n && (r ? t ? (r.beforeEnter(e), R(e, !0), r.enter(e)) : r.leave(e, () => {
			R(e, !1);
		}) : R(e, t));
	},
	beforeUnmount(e, { value: t }) {
		R(e, t);
	}
};
function R(e, t) {
	e.style.display = t ? e[I] : "none", e[ye] = !t;
}
var be = /* @__PURE__ */ Symbol(""), xe = /(?:^|;)\s*display\s*:/;
function Se(e, t, n) {
	let r = e.style, i = y(n), a = !1;
	if (n && !i) {
		if (t) {
			if (y(t)) for (let e of t.split(";")) {
				let t = e.slice(0, e.indexOf(":")).trim();
				n[t] ?? B(r, t, "");
			}
			else for (let e in t) n[e] ?? B(r, e, "");
		}
		for (let i in n) {
			i === "display" && (a = !0);
			let o = n[i];
			o == null ? B(r, i, "") : Te(e, i, !y(t) && t ? t[i] : void 0, o) || B(r, i, o);
		}
	} else if (i) {
		if (t !== n) {
			let e = r[be];
			e && (n += ";" + e), r.cssText = n, a = xe.test(n);
		}
	} else t && e.removeAttribute("style");
	I in e && (i && t === n || (e[I] = a ? r.display : ""), e[ye] && (r.display = "none"));
}
var z = /\s*!important$/;
function B(e, t, n) {
	if (c(n)) n.forEach((n) => B(e, t, n));
	else if (n ??= "", t.startsWith("--")) z.test(n) ? e.setProperty(t, n.replace(z, ""), "important") : e.setProperty(t, n);
	else {
		let r = we(e, t);
		z.test(n) ? e.setProperty(f(r), n.replace(z, ""), "important") : e[r] = n;
	}
}
var Ce = [
	"Webkit",
	"Moz",
	"ms"
], V = {};
function we(t, n) {
	let r = V[n];
	if (r) return r;
	let i = e(n);
	if (i !== "filter" && i in t) return V[n] = i;
	i = ne(i);
	for (let e = 0; e < Ce.length; e++) {
		let r = Ce[e] + i;
		if (r in t) return V[n] = r;
	}
	return n;
}
function Te(e, t, n, r) {
	return e.tagName === "TEXTAREA" && (t === "width" || t === "height") && y(r) && n === r;
}
var Ee = "http://www.w3.org/1999/xlink";
function De(e, n, r, i, a, o = t(n)) {
	i && n.startsWith("xlink:") ? r == null ? e.removeAttributeNS(Ee, n.slice(6, n.length)) : e.setAttributeNS(Ee, n, r) : r == null || o && !m(r) ? e.removeAttribute(n) : e.setAttribute(n, o ? "" : s(r) ? String(r) : r);
}
function Oe(e, t, n, r, i) {
	if (t === "innerHTML" || t === "textContent") {
		n != null && (e[t] = t === "innerHTML" ? P(n) : n);
		return;
	}
	let a = e.tagName;
	if (t === "value" && a !== "PROGRESS" && !a.includes("-")) {
		let r = a === "OPTION" ? e.getAttribute("value") || "" : e.value, i = n == null ? e.type === "checkbox" ? "on" : "" : String(n);
		r === i && "_value" in e || (e.value = i), n ?? e.removeAttribute(t), e._value = n;
		return;
	}
	let o = !1;
	if (n === "" || n == null) {
		let r = typeof e[t];
		r === "boolean" ? n = m(n) : n == null && r === "string" ? (n = "", o = !0) : r === "number" && (n = 0, o = !0);
	}
	try {
		e[t] = n;
	} catch {}
	o && e.removeAttribute(i || t);
}
function H(e, t, n, r) {
	e.addEventListener(t, n, r);
}
function ke(e, t, n, r) {
	e.removeEventListener(t, n, r);
}
var Ae = /* @__PURE__ */ Symbol("_vei");
function je(e, t, n, r, i = null) {
	let a = e[Ae] || (e[Ae] = {}), o = a[t];
	if (r && o) o.value = r;
	else {
		let [n, s] = Pe(t);
		r ? H(e, n, a[t] = Le(r, i), s) : o && (ke(e, n, o, s), a[t] = void 0);
	}
}
var Me = /(Once|Passive|Capture)$/, Ne = /^on:?(?:Once|Passive|Capture)$/;
function Pe(e) {
	let t, n;
	for (; (n = e.match(Me)) && !Ne.test(e);) t ||= {}, e = e.slice(0, e.length - n[1].length), t[n[1].toLowerCase()] = !0;
	return [e[2] === ":" ? e.slice(3) : f(e.slice(2)), t];
}
var U = 0, Fe = /* @__PURE__ */ Promise.resolve(), Ie = () => U ||= (Fe.then(() => U = 0), Date.now());
function Le(e, t) {
	let n = (e) => {
		if (!e._vts) e._vts = Date.now();
		else if (e._vts <= n.attached) return;
		let r = n.value;
		if (c(r)) {
			let n = e.stopImmediatePropagation;
			e.stopImmediatePropagation = () => {
				n.call(e), e._stopped = !0;
			};
			let i = r.slice(), a = [e];
			for (let n = 0; n < i.length && !e._stopped; n++) {
				let e = i[n];
				e && ce(e, t, 5, a);
			}
		} else ce(r, t, 5, [e]);
	};
	return n.value = e, n.attached = Ie(), n;
}
var W = (e) => e.charCodeAt(0) === 111 && e.charCodeAt(1) === 110 && e.charCodeAt(2) > 96 && e.charCodeAt(2) < 123, Re = (t, n, r, i, a, o) => {
	let s = a === "svg";
	n === "class" ? ve(t, i, s) : n === "style" ? Se(t, r, i) : de(n) ? h(n) || je(t, n, r, i, o) : (n[0] === "." ? (n = n.slice(1), 1) : n[0] === "^" ? (n = n.slice(1), 0) : ze(t, n, i, s)) ? (Oe(t, n, i), t.tagName.includes("-") || n !== "value" && n !== "checked" && n !== "selected" || De(t, n, i, s, o, n !== "value")) : t._isVueCE && (Be(t, n) || t._def.__asyncLoader && (/[A-Z]/.test(n) || !y(i))) ? Oe(t, e(n), i, o, n) : (n === "true-value" ? t._trueValue = i : n === "false-value" && (t._falseValue = i), De(t, n, i, s));
};
function ze(e, t, n, r) {
	if (r) return !!(t === "innerHTML" || t === "textContent" || t in e && W(t) && u(n));
	if (t === "spellcheck" || t === "draggable" || t === "translate" || t === "autocorrect" || t === "sandbox" && e.tagName === "IFRAME" || t === "form" || t === "list" && e.tagName === "INPUT" || t === "type" && e.tagName === "TEXTAREA") return !1;
	if (t === "width" || t === "height") {
		let t = e.tagName;
		if (t === "IMG" || t === "VIDEO" || t === "CANVAS" || t === "SOURCE") return !1;
	}
	return W(t) && y(n) ? !1 : t in e;
}
function Be(t, n) {
	let r = t._def.props;
	if (!r) return !1;
	let i = e(n);
	return Array.isArray(r) ? r.some((t) => e(t) === i) : Object.keys(r).some((t) => e(t) === i);
}
var Ve = (e) => {
	let t = e.props["onUpdate:modelValue"] || !1;
	return c(t) ? (e) => a(t, e) : t;
};
function He(e) {
	e.target.composing = !0;
}
function Ue(e) {
	let t = e.target;
	t.composing && (t.composing = !1, t.dispatchEvent(new Event("input")));
}
var G = /* @__PURE__ */ Symbol("_assign"), K = /* @__PURE__ */ Symbol("_initialValue");
function q(e, t, n) {
	return t && (e = e.trim()), n && (e = v(e)), e;
}
var We = {
	created(e, { modifiers: { lazy: t, trim: n, number: r } }, i) {
		e.parentNode && (e.type === "text" ? e[K] = e.defaultValue.replace(/[\r\n]/g, "") : e.type === "textarea" && (e[K] = e.defaultValue.replace(/\r\n?/g, "\n"))), e[G] = Ve(i);
		let a = r || i.props && i.props.type === "number";
		H(e, t ? "change" : "input", (t) => {
			t.target.composing || e[G](q(e.value, n, a));
		}), (n || a) && H(e, "change", () => {
			e.value = q(e.value, n, a);
		}), t || (H(e, "compositionstart", He), H(e, "compositionend", Ue), H(e, "change", Ue));
	},
	mounted(e, { value: t, modifiers: { trim: n, number: r } }) {
		let i = t ?? "", a = e[K];
		delete e[K], a !== void 0 && (e.type === "text" || e.type === "textarea") && e.value !== a ? e[G](q(e.value, n, r)) : e.value = i;
	},
	beforeUpdate(e, { value: t, oldValue: n, modifiers: { lazy: r, trim: i, number: a } }, o) {
		if (e[G] = Ve(o), e.composing) return;
		let s = (a || e.type === "number") && !/^0\d/.test(e.value) ? v(e.value) : e.value, c = t ?? "";
		if (s === c) return;
		let l = e.getRootNode();
		(l instanceof Document || l instanceof ShadowRoot) && l.activeElement === e && e.type !== "range" && (r && t === n || i && e.value.trim() === c) || (e.value = c);
	}
}, Ge = [
	"ctrl",
	"shift",
	"alt",
	"meta"
], Ke = {
	stop: (e) => e.stopPropagation(),
	prevent: (e) => e.preventDefault(),
	self: (e) => e.target !== e.currentTarget,
	ctrl: (e) => !e.ctrlKey,
	shift: (e) => !e.shiftKey,
	alt: (e) => !e.altKey,
	meta: (e) => !e.metaKey,
	left: (e) => "button" in e && e.button !== 0,
	middle: (e) => "button" in e && e.button !== 1,
	right: (e) => "button" in e && e.button !== 2,
	exact: (e, t) => Ge.some((n) => e[`${n}Key`] && !t.includes(n))
}, qe = (e, t) => {
	if (!e) return e;
	let n = e._withMods ||= {}, r = t.join(".");
	return n[r] || (n[r] = ((n, ...r) => {
		for (let e = 0; e < t.length; e++) {
			let r = Ke[t[e]];
			if (r && r(n, t)) return;
		}
		return e(n, ...r);
	}));
}, Je = /* @__PURE__ */ d({ patchProp: Re }, ge), Ye;
function Xe() {
	return Ye ||= ie(Je);
}
var Ze = ((...e) => {
	let t = Xe().createApp(...e), { mount: n } = t;
	return t.mount = (e) => {
		let r = $e(e);
		if (!r) return;
		let i = t._component;
		u(i) || i.render || i.template || (i.template = r.innerHTML), r.nodeType === 1 && (r.textContent = "");
		let a = n(r, !1, Qe(r));
		return r instanceof Element && (r.removeAttribute("v-cloak"), r.setAttribute("data-v-app", "")), a;
	}, t;
});
function Qe(e) {
	if (e instanceof SVGElement) return "svg";
	if (typeof MathMLElement == "function" && e instanceof MathMLElement) return "mathml";
}
function $e(e) {
	return y(e) ? document.querySelector(e) : e;
}
// src/controls/Badge.vue
var J = {
	__name: "Badge",
	props: { tone: {
		type: String,
		default: "neutral"
	} },
	setup(e) {
		let t = {
			neutral: "bg-secondary-lt",
			info: "bg-blue-lt",
			success: "bg-green-lt",
			danger: "bg-red-lt",
			warning: "bg-orange-lt",
			purple: "bg-purple-lt"
		};
		return (n, r) => (A(), C("span", { class: b(["badge", t[e.tone] || t.neutral]) }, [S(n.$slots, "default")], 2));
	}
}, Y = {
	__name: "MethodBadge",
	props: {
		method: {
			type: String,
			required: !0
		},
		selected: Boolean
	},
	setup(e) {
		let t = {
			GET: "success",
			POST: "info",
			PUT: "warning",
			PATCH: "purple",
			DELETE: "danger"
		};
		return (n, r) => (A(), D(J, {
			class: "font-monospace",
			tone: t[e.method],
			style: o({ outline: e.selected ? "2px solid currentColor" : void 0 })
		}, {
			default: j(() => [w(l(e.method), 1)]),
			_: 1
		}, 8, ["tone", "style"]));
	}
}, et = { class: "card" }, tt = {
	key: 0,
	class: "align-self-stretch d-flex align-items-center justify-content-center",
	style: { flex: "0 0 5rem" }
}, nt = {
	class: "text-break",
	style: { "min-width": "0" }
}, rt = { class: "h4 mb-0" }, it = {
	key: 0,
	class: "text-secondary mt-1 mb-0"
}, at = {
	key: 1,
	class: "card-body p-0"
}, X = {
	__name: "Panel",
	props: {
		description: String,
		insetHeader: Boolean
	},
	setup(e) {
		return (t, n) => (A(), C("section", et, [t.$slots.header || t.$slots.heading ? (A(), C("header", {
			key: 0,
			class: b(["card-header d-flex align-items-center gap-2 py-0", e.insetHeader ? "px-2" : "px-0"]),
			style: { "min-height": "3.75rem" }
		}, [S(t.$slots, "header", {}, () => [t.$slots.status ? (A(), C("div", tt, [S(t.$slots, "status")])) : O("", !0), x("div", nt, [x("h3", rt, [S(t.$slots, "heading")]), e.description ? (A(), C("p", it, l(e.description), 1)) : O("", !0)])])], 2)) : O("", !0), t.$slots.default ? (A(), C("div", at, [S(t.$slots, "default")])) : O("", !0)]));
	}
}, ot = { class: "w-100 px-2" }, st = { class: "input-icon" }, ct = {
	class: "list-group list-group-flush",
	"aria-label": "API endpoints"
}, lt = { class: "font-monospace fw-semibold text-break" }, ut = { class: "d-flex flex-wrap gap-1" }, dt = [
	"href",
	"aria-label",
	"aria-current",
	"onClick"
], ft = {
	key: 0,
	class: "card-body pt-0 text-secondary mb-0",
	role: "status"
}, pt = {
	__name: "EndpointList",
	props: {
		operations: Array,
		selected: Number
	},
	emits: ["select"],
	setup(e, { emit: t }) {
		let n = e, i = t, a = r(""), o = E(() => {
			let e = a.value.trim().toLowerCase();
			return n.operations.filter((t) => (t.identity + " " + (t.name || "")).toLowerCase().includes(e));
		}), s = E(() => Object.groupBy(o.value, (e) => e.path));
		function c(e, t) {
			e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || (e.preventDefault(), i("select", t));
		}
		return (t, n) => (A(), D(X, { class: "endpoint-list" }, {
			header: j(() => [x("div", ot, [x("div", st, [n[1] ||= x("span", {
				class: "input-icon-addon",
				"aria-hidden": "true"
			}, [x("svg", {
				class: "icon",
				viewBox: "0 0 24 24",
				fill: "none",
				stroke: "currentColor",
				"stroke-width": "2",
				"stroke-linecap": "round"
			}, [x("path", { d: "M2 5h20 M6 12h12 M9 19h6" })])], -1), _(x("input", {
				"onUpdate:modelValue": n[0] ||= (e) => a.value = e,
				class: "form-control rounded-0",
				type: "search",
				"aria-label": "Filter endpoints",
				placeholder: "Filter by path, method, or name"
			}, null, 512), [[We, a.value]])])])]),
			default: j(() => [x("nav", ct, [(A(!0), C(k, null, M(s.value, (t, n) => (A(), C("div", {
				key: n,
				class: "list-group-item py-2 px-3"
			}, [x("div", lt, l(n), 1), x("div", ut, [(A(!0), C(k, null, M(t, (t) => (A(), C("a", {
				key: t.id,
				href: "?id=" + t.id,
				class: "d-inline-flex align-items-center py-1 rounded text-decoration-none font-monospace",
				"aria-label": t.method + " " + n,
				"aria-current": t.id === e.selected ? "page" : null,
				onClick: (e) => c(e, t.id)
			}, [T(Y, {
				method: t.method,
				selected: t.id === e.selected
			}, null, 8, ["method", "selected"])], 8, dt))), 128))])]))), 128))]), o.value.length ? O("", !0) : (A(), C("p", ft, l(e.operations.length ? "No matching endpoints." : "No endpoints detected."), 1))]),
			_: 1
		}));
	}
}, mt = (e, t) => {
	let n = e.__vccOpts || e;
	for (let [e, r] of t) n[e] = r;
	return n;
}, ht = {
	key: 0,
	class: "request-field-row request-field-head px-3 py-2 small fw-semibold text-secondary"
}, gt = { class: "list-unstyled mb-0" }, _t = { class: "d-flex flex-wrap align-items-baseline gap-2" }, vt = ["aria-expanded", "onClick"], yt = {
	key: 1,
	class: "font-monospace text-break"
}, bt = { class: "text-secondary text-break" }, xt = {
	key: 2,
	class: "ms-auto text-secondary"
}, St = { class: "field-rules text-secondary text-break" }, Ct = { class: "field-requirement text-secondary" }, wt = {
	key: 0,
	class: "border-start ms-3"
}, Tt = /*#__PURE__*/ mt({
	__name: "FieldTable",
	props: {
		fields: Array,
		request: Boolean,
		nested: Boolean
	},
	setup(e) {
		let t = i(/* @__PURE__ */ new Set());
		function n(e) {
			t.has(e) ? t.delete(e) : t.add(e);
		}
		let r = (e) => (e || "mixed").replace(/(?:\w+\\)+/g, "");
		return (i, a) => {
			let o = ue("FieldTable", !0);
			return A(), C(k, null, [e.request && !e.nested ? (A(), C("div", ht, [...a[0] ||= [
				x("span", null, "Field", -1),
				x("span", { class: "field-source" }, "Source", -1),
				x("span", { class: "field-rules" }, "Validation", -1),
				x("span", { class: "field-requirement" }, "Required", -1)
			]])) : O("", !0), x("ul", gt, [(A(!0), C(k, null, M(e.fields, (i) => (A(), C("li", {
				key: i.source + ":" + i.sourceName,
				class: "border-top"
			}, [x("div", { class: b(["px-3 py-2", { "request-field-row": e.request }]) }, [x("div", _t, [
				i.children?.length ? (A(), C("button", {
					key: 0,
					type: "button",
					class: "bg-transparent p-0 border-0 text-reset fw-bold font-monospace text-break",
					"aria-expanded": !t.has(i),
					onClick: (e) => n(i)
				}, l(i.sourceName), 9, vt)) : (A(), C("strong", yt, l(i.sourceName), 1)),
				x("code", bt, l(r(i.type)), 1),
				e.request ? O("", !0) : (A(), C("small", xt, l(i.required ? "Required" : "Optional"), 1))
			]), e.request ? (A(), C(k, { key: 0 }, [
				T(J, { class: "field-source" }, {
					default: j(() => [w(l(i.source), 1)]),
					_: 2
				}, 1024),
				x("small", St, [i.validationRules.length ? (A(), C(k, { key: 0 }, [a[1] ||= x("span", { class: "d-md-none" }, "Validation: ", -1), w(l(i.validationRules.map(r).join(", ")), 1)], 64)) : O("", !0)]),
				x("small", Ct, l(i.required ? "Required" : "Optional"), 1)
			], 64)) : O("", !0)], 2), i.children?.length ? _((A(), C("div", wt, [T(o, {
				fields: i.children,
				request: e.request,
				nested: ""
			}, null, 8, ["fields", "request"])], 512)), [[L, !t.has(i)]]) : O("", !0)]))), 128))])], 64);
		};
	}
}, [["__scopeId", "data-v-700d8758"]]), Et = {
	id: "panel-Docs",
	role: "tabpanel",
	"aria-labelledby": "tab-Docs",
	tabindex: "0"
}, Dt = { class: "d-flex align-items-center flex-wrap gap-2 w-100" }, Ot = {
	class: "flex-grow-1 text-break",
	style: {
		"min-width": "0",
		"flex-basis": "8rem"
	}
}, kt = { class: "h4 font-monospace mb-0" }, At = {
	key: 0,
	class: "text-secondary mt-1 mb-0"
}, jt = { class: "d-grid gap-2" }, Mt = {
	key: 0,
	class: "text-secondary"
}, Nt = {
	key: 1,
	class: "d-grid gap-2"
}, Pt = {
	key: 0,
	class: "font-monospace text-break"
}, Ft = { key: 1 }, It = { class: "d-grid gap-2" }, Lt = { class: "font-monospace text-break" }, Rt = {
	__name: "EndpointDocs",
	props: { operation: Object },
	setup(e) {
		let t = e, n = (e) => (e || "mixed").replace(/(?:\w+\\)+/g, ""), r = E(() => Object.groupBy(t.operation.requestFields, (e) => e.model || "")), i = E(() => {
			let e = t.operation;
			return [{
				status: e.successStatus ?? 200,
				type: e.responseType,
				fields: e.responseFields,
				success: !0
			}, ...e.errorResponses];
		});
		return (t, a) => (A(), C("div", Et, [T(X, {
			class: "mb-2",
			"inset-header": ""
		}, {
			header: j(() => [x("div", Dt, [T(Y, { method: e.operation.method }, null, 8, ["method"]), x("div", Ot, [x("h2", kt, l(e.operation.path), 1), e.operation.description ? (A(), C("p", At, l(e.operation.description), 1)) : O("", !0)])])]),
			_: 1
		}), x("article", jt, [
			a[0] ||= x("h2", { class: "h3 mb-0" }, "Request fields", -1),
			e.operation.requestFields.length ? (A(), C("div", Nt, [(A(!0), C(k, null, M(r.value, (e, t) => (A(), D(X, {
				key: t,
				"inset-header": ""
			}, {
				heading: j(() => [t ? (A(), C("span", Pt, l(n(t)), 1)) : (A(), C("span", Ft, "Request parameters"))]),
				default: j(() => [T(Tt, {
					fields: e,
					request: ""
				}, null, 8, ["fields"])]),
				_: 2
			}, 1024))), 128))])) : (A(), C("p", Mt, "No request fields detected.")),
			a[1] ||= x("h2", { class: "h3 mt-2 mb-0" }, "Responses", -1),
			x("div", It, [(A(!0), C(k, null, M(i.value, (e, t) => (A(), D(X, {
				key: t,
				description: e.description,
				"inset-header": ""
			}, le({
				status: j(() => [T(J, { tone: e.success ? "success" : "danger" }, {
					default: j(() => [w(l(e.status), 1)]),
					_: 2
				}, 1032, ["tone"])]),
				heading: j(() => [x("span", Lt, l(n(e.type)), 1)]),
				_: 2
			}, [e.fields.length ? {
				name: "default",
				fn: j(() => [T(Tt, { fields: e.fields }, null, 8, ["fields"])]),
				key: "0"
			} : void 0]), 1032, ["description"]))), 128))])
		])]));
	}
}, zt = {
	key: 0,
	class: "p-3 border-bottom"
}, Bt = { class: "mb-0" }, Vt = { class: "font-monospace w-25 text-break" }, Ht = [
	"value",
	"required",
	"onInput"
], Ut = { class: "font-monospace w-25 text-break" }, Wt = [
	"placeholder",
	"required",
	"value",
	"onInput"
], Gt = {
	__name: "RequestParameters",
	props: /*@__PURE__*/ ae({ operation: Object }, {
		modelValue: {
			type: String,
			required: !0
		},
		modelModifiers: {}
	}),
	emits: ["update:modelValue"],
	setup(e) {
		let t = e, n = g(e, "modelValue"), r = E(() => {
			let [e, t = ""] = n.value.split(/#(.*)/s), [r, i = ""] = e.split(/\?(.*)/s);
			return {
				path: r,
				query: i,
				hash: t ? "#" + t : ""
			};
		}), i = E(() => t.operation.path.split("/")), a = E(() => i.value.flatMap((e, t) => {
			let n = /^\{(\w+)(\*)?\}$/.exec(e);
			return n ? [{
				name: n[1],
				wildcard: !!n[2],
				index: t,
				token: e
			}] : [];
		})), o = E(() => t.operation.requestFields.filter((e) => e.source === "query")), s = E(() => new URLSearchParams(r.value.query));
		function c(e) {
			let t = r.value.path.split("/"), n = e.wildcard ? t.slice(e.index).join("/") : t[e.index];
			if (!n || n === e.token) return "";
			try {
				return decodeURIComponent(n);
			} catch {
				return n;
			}
		}
		function u(e, t) {
			let i = r.value.path.split("/"), a = e.wildcard ? t.split("/").map(encodeURIComponent).join("/") : encodeURIComponent(t);
			i.splice(e.index, e.wildcard ? i.length : 1, a || e.token), n.value = i.join("/") + (r.value.query ? "?" + r.value.query : "") + r.value.hash;
		}
		function d(e, t) {
			let i = new URLSearchParams(s.value);
			t === "" ? i.delete(e) : i.set(e, t), n.value = r.value.path + (i.size ? "?" + i.toString() : "") + r.value.hash;
		}
		return (e, t) => a.value.length || o.value.length ? (A(), C("div", zt, [x("fieldset", Bt, [
			t[0] ||= x("legend", { class: "visually-hidden" }, "Parameters", -1),
			(A(!0), C(k, null, M(a.value, (e) => (A(), C("label", {
				key: "path-" + e.name,
				class: "d-flex align-items-center gap-2 mb-1"
			}, [x("span", Vt, l(e.name), 1), x("input", {
				class: "form-control form-control-sm rounded-0",
				value: c(e),
				required: r.value.path.split("/").includes(e.token) && !e.wildcard,
				onInput: (t) => u(e, t.target.value)
			}, null, 40, Ht)]))), 128)),
			(A(!0), C(k, null, M(o.value, (e) => (A(), C("label", {
				key: "query-" + e.sourceName,
				class: "d-flex align-items-center gap-2 mb-1"
			}, [x("span", Ut, l(e.sourceName), 1), x("input", {
				class: "form-control form-control-sm rounded-0",
				placeholder: e.type,
				required: e.required,
				value: s.value.get(e.sourceName) ?? "",
				onInput: (t) => d(e.sourceName, t.target.value)
			}, null, 40, Wt)]))), 128))
		])])) : O("", !0);
	}
};
// src/preferences.js
function Z(e) {
	try {
		return localStorage.getItem(e);
	} catch {}
	return null;
}
function Q(e, t) {
	try {
		localStorage.setItem(e, t);
	} catch {}
}
// src/TryPanel.vue
var Kt = {
	id: "panel-Try",
	class: "try-panels",
	role: "tabpanel",
	"aria-labelledby": "tab-Try",
	tabindex: "0"
}, qt = { class: "p-2 w-100" }, Jt = { class: "input-group" }, Yt = { class: "input-group-text" }, Xt = ["disabled"], Zt = { class: "request-content" }, Qt = { class: "d-flex align-items-center gap-2 p-2 w-100" }, $t = {
	role: "status",
	class: "ms-auto"
}, en = {
	key: 1,
	class: "mb-0 p-2",
	"aria-live": "polite"
}, tn = {
	__name: "TryPanel",
	props: {
		operation: Object,
		sendUrl: String,
		active: Boolean
	},
	setup(e) {
		let t = se(() => import("./BodyEditor-BmYU8zWx.js")), r = e, a = /* @__PURE__ */ new Map(), o = p(), s = (e) => "atom.api-explorer.draft:" + r.sendUrl + ":" + e.identity, c = (e) => "atom.api-explorer.response:" + r.sendUrl + ":" + e.identity;
		function u(e) {
			switch (e.type?.replace(/^\?/, "")) {
				case "int":
				case "float": return 1;
				case "bool": return !1;
				case "array": return [];
				default: return /title/i.test(e.name) ? "Sample title" : /summary/i.test(e.name) ? "Sample summary" : "Sample value";
			}
		}
		function d(e) {
			try {
				let t = JSON.parse(Z(e));
				if (typeof t?.url == "string" && typeof t.body == "string") return {
					url: t.url,
					body: t.body
				};
			} catch {}
		}
		function f(e) {
			let t = e.requestFields.filter((e) => e.source === "body"), n = d(s(e)), r = Z(c(e));
			return i({
				url: n?.url ?? e.path,
				body: n?.body ?? JSON.stringify(Object.fromEntries(t.map((e) => [e.sourceName, u(e)])), null, 2),
				preview: r ?? "Send a request to see the response.",
				pending: !1
			});
		}
		n(() => r.operation, (e, t, r) => {
			a.has(e.id) || a.set(e.id, f(e));
			let i = a.get(e.id);
			o.value = i, r(n([() => i.url, () => i.body], ([t, n]) => {
				Q(s(e), JSON.stringify({
					url: t,
					body: n
				}));
			}, { flush: "sync" }));
		}, { immediate: !0 });
		let m = E(() => {
			let e = o.value.preview, t = /^(HTTP (\d{3})[^\r\n]*)\r?\n\r?\n/.exec(e);
			if (!t) return { body: e };
			let n = Number(t[2]);
			return {
				status: t[1],
				tone: n >= 400 ? "danger" : n >= 200 && n < 300 ? "success" : "info",
				body: e.slice(t[0].length)
			};
		});
		async function h() {
			let e = o.value;
			if (e.pending) return;
			let t = c(r.operation);
			e.pending = !0;
			try {
				let n = await fetch(r.sendUrl, {
					method: "POST",
					body: new URLSearchParams({
						method: r.operation.method,
						url: e.url,
						body: e.body
					})
				});
				if (!n.ok) throw Error("HTTP " + n.status);
				e.preview = (await n.json()).preview ?? "Endpoint unavailable.", e.preview.startsWith("HTTP ") && Q(t, e.preview);
			} catch (t) {
				e.preview = "Request failed: " + t.message;
			} finally {
				e.pending = !1;
			}
		}
		return (n, r) => (A(), C("div", Kt, [x("form", {
			"aria-label": "Request editor",
			onSubmit: qe(h, ["prevent"])
		}, [T(X, { class: "h-100 overflow-hidden" }, {
			header: j(() => [x("div", qt, [x("div", Jt, [
				x("span", Yt, [T(Y, { method: e.operation.method }, null, 8, ["method"])]),
				_(x("input", {
					"onUpdate:modelValue": r[0] ||= (e) => o.value.url = e,
					class: "form-control",
					"aria-label": "Request URL",
					required: ""
				}, null, 512), [[We, o.value.url]]),
				x("button", {
					class: "btn btn-primary",
					type: "submit",
					disabled: o.value.pending
				}, l(o.value.pending ? "Sending…" : "Send"), 9, Xt)
			])])]),
			default: j(() => [x("div", Zt, [T(Gt, {
				modelValue: o.value.url,
				"onUpdate:modelValue": r[1] ||= (e) => o.value.url = e,
				operation: e.operation
			}, null, 8, ["modelValue", "operation"]), e.active ? (A(), D(re(t), {
				key: e.operation.id,
				modelValue: o.value.body,
				"onUpdate:modelValue": r[2] ||= (e) => o.value.body = e,
				label: "Request body"
			}, null, 8, ["modelValue"])) : O("", !0)])]),
			_: 1
		})], 32), T(X, { class: "response-panel overflow-hidden" }, {
			header: j(() => [x("div", Qt, [r[3] ||= x("h3", { class: "h4 mb-0" }, "Response", -1), x("span", $t, [m.value.status ? (A(), D(J, {
				key: 0,
				tone: m.value.tone
			}, {
				default: j(() => [w(l(m.value.status), 1)]),
				_: 1
			}, 8, ["tone"])) : O("", !0)])])]),
			default: j(() => [e.active && m.value.status && m.value.body ? (A(), D(re(t), {
				key: 0,
				"model-value": m.value.body,
				label: "Response body",
				"read-only": ""
			}, null, 8, ["model-value"])) : m.value.body ? (A(), C("pre", en, l(m.value.body), 1)) : O("", !0)]),
			_: 1
		})]));
	}
}, nn = { class: "col-12 col-lg-3" }, rn = {
	key: 0,
	class: "col-12 col-lg-9"
}, an = [
	"id",
	"aria-selected",
	"aria-controls",
	"tabindex",
	"onClick"
], on = "atom.api-explorer.mode", sn = {
	__name: "App",
	props: {
		operations: Array,
		sendUrl: String
	},
	setup(e) {
		let t = e, i = ["Docs", "Try"], a = "atom.api-explorer.endpoint:" + t.sendUrl, o = Z(on), s = r(i.includes(o) ? o : "Try");
		n(s, (e) => Q(on, e), { flush: "sync" });
		function c(e) {
			let t = {
				ArrowLeft: 1,
				ArrowRight: 1,
				Home: 0,
				End: 1
			};
			if (!(e.key in t)) return;
			e.preventDefault();
			let n = e.key.startsWith("Arrow") ? 1 - i.indexOf(s.value) : t[e.key];
			s.value = i[n], e.currentTarget.querySelectorAll("[role=tab]")[n].focus();
		}
		function u() {
			let e = Number(new URL(location.href).searchParams.get("id"));
			return Number.isInteger(e) ? Math.max(0, Math.min(e, t.operations.length - 1)) : 0;
		}
		function d() {
			if (new URL(location.href).searchParams.has("id")) return u();
			let e = Z(a), n = t.operations.findIndex((t) => t.identity === e);
			return n >= 0 ? n : 0;
		}
		let f = d(), p = r(f), m = E(() => t.operations[p.value]);
		n(m, (e) => {
			e && Q(a, e.identity);
		}, {
			immediate: !0,
			flush: "sync"
		});
		function h(e) {
			e !== p.value && (history.pushState(null, "", "?id=" + e), p.value = e);
		}
		function g() {
			p.value = new URL(location.href).searchParams.has("id") ? u() : f;
		}
		let v;
		return te(() => {
			window.addEventListener("popstate", g);
			let e = document.getElementById("api-explorer-modes")?.closest("header");
			e && (v = new ResizeObserver(() => {
				document.documentElement.style.setProperty("--explorer-navbar-height", e.getBoundingClientRect().height + "px");
			}), v.observe(e));
		}), ee(() => {
			window.removeEventListener("popstate", g), v?.disconnect(), document.documentElement.style.removeProperty("--explorer-navbar-height");
		}), (t, n) => (A(), C("div", { class: b(["row g-2", { "try-workspace": m.value && s.value === "Try" }]) }, [x("aside", nn, [T(pt, {
			operations: e.operations,
			selected: p.value,
			onSelect: h
		}, null, 8, ["operations", "selected"])]), m.value ? (A(), C("section", rn, [
			(A(), D(oe, { to: "#api-explorer-modes" }, [x("div", {
				class: "nav nav-tabs border-0 flex-nowrap ms-auto",
				role: "tablist",
				"aria-label": "Endpoint mode",
				onKeydown: c
			}, [(A(), C(k, null, M(i, (e) => x("button", {
				id: "tab-" + e,
				key: e,
				type: "button",
				role: "tab",
				class: b(["nav-link", { active: s.value === e }]),
				"aria-selected": s.value === e,
				"aria-controls": "panel-" + e,
				tabindex: s.value === e ? 0 : -1,
				onClick: (t) => s.value = e
			}, l(e), 11, an)), 64))], 32)])),
			_((A(), D(Rt, {
				key: p.value,
				operation: m.value
			}, null, 8, ["operation"])), [[L, s.value === "Docs"]]),
			_(T(tn, {
				active: s.value === "Try",
				operation: m.value,
				"send-url": e.sendUrl
			}, null, 8, [
				"active",
				"operation",
				"send-url"
			]), [[L, s.value === "Try"]])
		])) : O("", !0)], 2));
	}
}, $ = document.querySelector("#api-explorer"), cn = location.pathname.replace(/\/$/, "");
async function ln() {
	let e = await fetch(cn + "/catalog", { headers: { Accept: "application/json" } });
	if (!e.ok) throw Error("Catalog returned HTTP " + e.status);
	let { endpoints: t } = await e.json();
	Ze(sn, {
		operations: t.flatMap((e) => e.methods.map((t) => ({
			...e,
			method: t
		}))).map((e, t) => ({
			...e,
			id: t,
			identity: e.method + " " + e.path
		})),
		sendUrl: cn + "/try"
	}).mount($);
}
$ && ln().catch((e) => {
	$.setAttribute("role", "alert"), $.textContent = "Unable to load the endpoint catalog. Reload the page to retry.", console.error("API Explorer could not start.", e);
});
