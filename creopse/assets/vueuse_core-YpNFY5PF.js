import { i as _, __tla as __tla_0 } from "./ckeditor_ckeditor5-vue-noZaNQGB.js";
import { t as z, n as P, u as j, p as A, i as H, a as F, w as Y, b as U, c as G, d as Q, e as X, __tla as __tla_1 } from "./vueuse_shared-D0CVoBVh.js";
let We, Ie, ie, Re, Ee;
let __tla = Promise.all([
    (()=>{
        try {
            return __tla_0;
        } catch  {}
    })(),
    (()=>{
        try {
            return __tla_1;
        } catch  {}
    })()
]).then(async ()=>{
    const { Fragment: le, TransitionGroup: re, computed: E, defineComponent: ce, getCurrentInstance: q, h: de, hasInjectionContext: D, inject: pe, isReadonly: fe, isRef: ve, markRaw: me, nextTick: he, onBeforeUpdate: be, onMounted: J, onUpdated: ge, reactive: we, readonly: ye, ref: Se, shallowReactive: xe, shallowReadonly: V, shallowRef: y, toRaw: K, toValue: x, unref: Z, watch: $, watchEffect: ee } = await _("vue"), T = H ? window : void 0, k = H ? window.navigator : void 0;
    function S(o) {
        var t;
        const c = x(o);
        return (t = c?.$el) !== null && t !== void 0 ? t : c;
    }
    function W(...o) {
        const t = (n, a, i, s)=>(n.addEventListener(a, i, s), ()=>n.removeEventListener(a, i, s)), c = E(()=>{
            const n = F(x(o[0])).filter((a)=>a != null);
            return n.every((a)=>typeof a != "string") ? n : void 0;
        });
        return Y(()=>{
            var n, a;
            return [
                (n = (a = c.value) === null || a === void 0 ? void 0 : a.map((i)=>S(i))) !== null && n !== void 0 ? n : [
                    T
                ].filter((i)=>i != null),
                F(x(c.value ? o[1] : o[0])),
                F(Z(c.value ? o[2] : o[1])),
                x(c.value ? o[3] : o[2])
            ];
        }, ([n, a, i, s], u, p)=>{
            if (!n?.length || !a?.length || !i?.length) return;
            const f = X(s) ? {
                ...s
            } : s, d = n.flatMap((e)=>a.flatMap((r)=>i.map((h)=>t(e, r, h, f))));
            p(()=>{
                d.forEach((e)=>e());
            });
        }, {
            flush: "post"
        });
    }
    Re = function(o, t, c = {}) {
        const { window: n = T, ignore: a = [], capture: i = !0, detectIframe: s = !1, controls: u = !1 } = c;
        if (!n) return u ? {
            stop: P,
            cancel: P,
            trigger: P
        } : P;
        let p = !0;
        const f = (l)=>x(a).some((v)=>{
                if (typeof v == "string") return Array.from(n.document.querySelectorAll(v)).some((b)=>b === l.target || l.composedPath().includes(b));
                {
                    const b = S(v);
                    return b && (l.target === b || l.composedPath().includes(b));
                }
            });
        function d(l) {
            const v = x(l);
            return v && v.$.subTree.shapeFlag === 16;
        }
        function e(l, v) {
            const b = x(l), C = b.$.subTree && b.$.subTree.children;
            return C == null || !Array.isArray(C) ? !1 : C.some((M)=>M.el === v.target || v.composedPath().includes(M.el));
        }
        const r = (l)=>{
            const v = S(o);
            if (l.target != null && !(!(v instanceof Element) && d(o) && e(o, l)) && !(!v || v === l.target || l.composedPath().includes(v))) {
                if ("detail" in l && l.detail === 0 && (p = !f(l)), !p) {
                    p = !0;
                    return;
                }
                t(l);
            }
        };
        let h = !1;
        const w = [
            W(n, "click", (l)=>{
                h || (h = !0, setTimeout(()=>{
                    h = !1;
                }, 0), r(l));
            }, {
                passive: !0,
                capture: i
            }),
            W(n, "pointerdown", (l)=>{
                const v = S(o);
                p = !f(l) && !!(v && !l.composedPath().includes(v));
            }, {
                passive: !0
            }),
            s && W(n, "blur", (l)=>{
                setTimeout(()=>{
                    const v = S(o);
                    let b = n.document.activeElement;
                    for(; b?.shadowRoot;)b = b.shadowRoot.activeElement;
                    b?.tagName === "IFRAME" && !v?.contains(n.document.activeElement) && t(l);
                }, 0);
            }, {
                passive: !0
            })
        ].filter(Boolean), R = ()=>w.forEach((l)=>l());
        return u ? {
            stop: R,
            cancel: ()=>{
                p = !1;
            },
            trigger: (l)=>{
                p = !0, r(l), p = !1;
            }
        } : R;
    };
    function te() {
        const o = y(!1), t = q();
        return t && J(()=>{
            o.value = !0;
        }, t), o;
    }
    function B(o) {
        const t = te();
        return E(()=>(t.value, !!o()));
    }
    const oe = Symbol("vueuse-ssr-width");
    function ne() {
        const o = D() ? G(oe, null) : null;
        return typeof o == "number" ? o : void 0;
    }
    ie = function(o, t = {}) {
        const { window: c = T, ssrWidth: n = ne() } = t, a = B(()=>c && "matchMedia" in c && typeof c.matchMedia == "function"), i = y(typeof n == "number"), s = y(), u = y(!1), p = (f)=>{
            u.value = f.matches;
        };
        return ee(()=>{
            if (i.value) {
                i.value = !a.value;
                const f = x(o).split(",");
                u.value = f.some((d)=>{
                    const e = d.includes("not all"), r = d.match(/\(\s*min-width:\s*(-?\d+(?:\.\d*)?[a-z]+\s*)\)/), h = d.match(/\(\s*max-width:\s*(-?\d+(?:\.\d*)?[a-z]+\s*)\)/);
                    let w = !!(r || h);
                    return r && w && (w = n >= A(r[1])), h && w && (w = n <= A(h[1])), e ? !w : w;
                });
                return;
            }
            a.value && (s.value = c.matchMedia(x(o)), u.value = s.value.matches);
        }), W(s, "change", p, {
            passive: !0
        }), E(()=>u.value);
    };
    function L(o, t = {}) {
        const { controls: c = !1, navigator: n = k } = t, a = B(()=>n && "permissions" in n), i = y(), s = typeof o == "string" ? {
            name: o
        } : o, u = y(), p = ()=>{
            var d, e;
            u.value = (d = (e = i.value) === null || e === void 0 ? void 0 : e.state) !== null && d !== void 0 ? d : "prompt";
        };
        W(i, "change", p, {
            passive: !0
        });
        const f = Q(async ()=>{
            if (a.value) {
                if (!i.value) try {
                    i.value = await n.permissions.query(s);
                } catch  {
                    i.value = void 0;
                } finally{
                    p();
                }
                if (c) return K(i.value);
            }
        });
        return f(), c ? {
            state: u,
            isSupported: a,
            query: f
        } : u;
    }
    Ie = function(o = {}) {
        const { navigator: t = k, read: c = !1, source: n, copiedDuring: a = 1500, legacy: i = !1 } = o, s = B(()=>t && "clipboard" in t), u = L("clipboard-read"), p = L("clipboard-write"), f = E(()=>s.value || i), d = y(""), e = y(!1), r = y(!1), h = j(()=>e.value = !1, a, {
            immediate: !1
        });
        let w = 0;
        async function R() {
            let g = !(s.value && M(u.value));
            if (!g) try {
                d.value = await t.clipboard.readText();
            } catch  {
                g = !0;
            }
            g && (d.value = C());
        }
        f.value && c && W([
            "copy",
            "cut"
        ], R, {
            passive: !0
        });
        async function l(g) {
            const m = g ?? x(n);
            if (f.value && m != null) {
                r.value = !0;
                let I = !(s.value && M(p.value));
                if (!I) try {
                    const N = v(m);
                    await t.clipboard.write([
                        N
                    ]);
                } catch  {
                    I = !0;
                }
                if (I) if (typeof m == "string") d.value = m, b(m);
                else {
                    const N = ++w, O = await m();
                    O != null && N === w && (d.value = O, b(O));
                }
                e.value = !0, h.start(), r.value = !1;
            }
        }
        function v(g) {
            return typeof g == "string" ? (d.value = g, new ClipboardItem({
                "text/plain": g
            })) : new ClipboardItem({
                "text/plain": g().then((m = "")=>(d.value = m, new Blob([
                        m
                    ], {
                        type: "text/plain"
                    })))
            });
        }
        function b(g) {
            const m = document.createElement("textarea");
            m.value = g, m.style.position = "absolute", m.style.opacity = "0", m.setAttribute("readonly", ""), document.body.appendChild(m), m.select(), document.execCommand("copy"), m.remove();
        }
        function C() {
            var g, m, I;
            return (g = (m = document) === null || m === void 0 || (I = m.getSelection) === null || I === void 0 || (I = I.call(m)) === null || I === void 0 ? void 0 : I.toString()) !== null && g !== void 0 ? g : "";
        }
        function M(g) {
            return g === "granted" || g === "prompt";
        }
        return {
            copyPending: V(r),
            isSupported: f,
            text: V(d),
            copied: V(e),
            copy: l
        };
    };
    function se(o, t, c = {}) {
        const { window: n = T, ...a } = c;
        let i;
        const s = B(()=>n && "ResizeObserver" in n), u = ()=>{
            i && (i.disconnect(), i = void 0);
        }, p = E(()=>{
            const e = x(o);
            return Array.isArray(e) ? e.map((r)=>S(r)) : [
                S(e)
            ];
        }), f = $(p, (e)=>{
            if (u(), s.value && n) {
                i = new ResizeObserver(t);
                for (const r of e)r instanceof Element && i.observe(r, a);
            }
        }, {
            immediate: !0,
            flush: "post"
        }), d = ()=>{
            u(), f();
        };
        return U(d), {
            isSupported: s,
            stop: d
        };
    }
    We = function(o, t = {
        width: 0,
        height: 0
    }, c = {}) {
        const { window: n = T, box: a = "content-box" } = c, i = E(()=>{
            var e;
            return (e = S(o)) === null || e === void 0 || (e = e.namespaceURI) === null || e === void 0 ? void 0 : e.includes("svg");
        }), s = y(t.width), u = y(t.height), { stop: p } = se(o, ([e])=>{
            const r = a === "border-box" ? e.borderBoxSize : a === "content-box" ? e.contentBoxSize : e.devicePixelContentBoxSize;
            if (n && i.value) {
                const h = S(o);
                if (h) {
                    const w = h.getBoundingClientRect();
                    s.value = w.width, u.value = w.height;
                }
            } else if (r) {
                const h = F(r);
                s.value = h.reduce((w, { inlineSize: R })=>w + R, 0), u.value = h.reduce((w, { blockSize: R })=>w + R, 0);
            } else s.value = e.contentRect.width, u.value = e.contentRect.height;
        }, c);
        z(()=>{
            const e = S(o);
            if (e && "offsetWidth" in e) if (a === "content-box" && n) {
                const r = n.getComputedStyle(e), h = Number.parseFloat(r.paddingLeft) + Number.parseFloat(r.paddingRight), w = Number.parseFloat(r.paddingTop) + Number.parseFloat(r.paddingBottom), R = Number.parseFloat(r.borderLeftWidth) + Number.parseFloat(r.borderRightWidth), l = Number.parseFloat(r.borderTopWidth) + Number.parseFloat(r.borderBottomWidth);
                s.value = e.offsetWidth - h - R, u.value = e.offsetHeight - w - l;
            } else s.value = e.offsetWidth, u.value = e.offsetHeight;
            else e && (s.value = t.width, u.value = t.height);
        });
        const f = $(()=>S(o), (e)=>{
            s.value = e ? t.width : 0, u.value = e ? t.height : 0;
        });
        function d() {
            p(), f();
        }
        return {
            width: s,
            height: u,
            stop: d
        };
    };
    Ee = function(o = {}) {
        const { window: t = T, initialWidth: c = Number.POSITIVE_INFINITY, initialHeight: n = Number.POSITIVE_INFINITY, listenOrientation: a = !0, includeScrollbar: i = !0, type: s = "inner" } = o, u = y(c), p = y(n), f = ()=>{
            if (t) if (s === "outer") u.value = t.outerWidth, p.value = t.outerHeight;
            else if (s === "visual" && t.visualViewport) {
                const { width: e, height: r, scale: h } = t.visualViewport;
                u.value = Math.round(e * h), p.value = Math.round(r * h);
            } else i ? (u.value = t.innerWidth, p.value = t.innerHeight) : (u.value = t.document.documentElement.clientWidth, p.value = t.document.documentElement.clientHeight);
        };
        f(), z(f);
        const d = {
            passive: !0
        };
        if (W("resize", f, d), t && s === "visual" && t.visualViewport && W(t.visualViewport, "resize", f, d), a) {
            const e = ie("(orientation: portrait)");
            $(e, ()=>f());
        }
        return {
            width: u,
            height: p
        };
    };
});
export { We as a, Ie as b, ie as c, Re as o, Ee as u, __tla };
