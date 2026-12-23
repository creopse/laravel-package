import { i as j } from "./federation-runtime-292sBUFb.js";
import { t as N, w as Y, n as F, a as L, p as $, i as k, b as H, c as U, u as G, d as Q, e as X, f as q, __tla as __tla_0 } from "./vueuse_shared-gAziqU-O.js";
let W, Me, Ce, se, Ee, ae, Ie, We;
let __tla = Promise.all([
    (()=>{
        try {
            return __tla_0;
        } catch  {}
    })()
]).then(async ()=>{
    const { Fragment: le, TransitionGroup: ce, computed: E, defineComponent: de, getCurrentInstance: D, h: fe, hasInjectionContext: J, inject: pe, isReadonly: ve, isRef: me, markRaw: he, nextTick: be, onBeforeUpdate: ge, onMounted: K, onUpdated: we, reactive: ye, readonly: Se, ref: xe, shallowReactive: Re, shallowReadonly: V, shallowRef: S, toRaw: Z, toValue: R, unref: ee, watch: z, watchEffect: te } = await j("vue"), M = k ? window : void 0, _ = k ? window.navigator : void 0;
    function x(o) {
        var n;
        const l = R(o);
        return (n = l?.$el) !== null && n !== void 0 ? n : l;
    }
    W = function(...o) {
        const n = (t, u, i, s)=>(t.addEventListener(u, i, s), ()=>t.removeEventListener(u, i, s)), l = E(()=>{
            const t = N(R(o[0])).filter((u)=>u != null);
            return t.every((u)=>typeof u != "string") ? t : void 0;
        });
        return Y(()=>{
            var t, u;
            return [
                (t = (u = l.value) === null || u === void 0 ? void 0 : u.map((i)=>x(i))) !== null && t !== void 0 ? t : [
                    M
                ].filter((i)=>i != null),
                N(R(l.value ? o[1] : o[0])),
                N(ee(l.value ? o[2] : o[1])),
                R(l.value ? o[3] : o[2])
            ];
        }, ([t, u, i, s], r, p)=>{
            if (!t?.length || !u?.length || !i?.length) return;
            const v = q(s) ? {
                ...s
            } : s, c = t.flatMap((d)=>u.flatMap((e)=>i.map((f)=>n(d, e, f, v))));
            p(()=>{
                c.forEach((d)=>d());
            });
        }, {
            flush: "post"
        });
    };
    Ie = function(o, n, l = {}) {
        const { window: t = M, ignore: u = [], capture: i = !0, detectIframe: s = !1, controls: r = !1 } = l;
        if (!t) return r ? {
            stop: F,
            cancel: F,
            trigger: F
        } : F;
        let p = !0;
        const v = (a)=>R(u).some((m)=>{
                if (typeof m == "string") return Array.from(t.document.querySelectorAll(m)).some((b)=>b === a.target || a.composedPath().includes(b));
                {
                    const b = x(m);
                    return b && (a.target === b || a.composedPath().includes(b));
                }
            });
        function c(a) {
            const m = R(a);
            return m && m.$.subTree.shapeFlag === 16;
        }
        function d(a, m) {
            const b = R(a), C = b.$.subTree && b.$.subTree.children;
            return C == null || !Array.isArray(C) ? !1 : C.some((T)=>T.el === m.target || m.composedPath().includes(T.el));
        }
        const e = (a)=>{
            const m = x(o);
            if (a.target != null && !(!(m instanceof Element) && c(o) && d(o, a)) && !(!m || m === a.target || a.composedPath().includes(m))) {
                if ("detail" in a && a.detail === 0 && (p = !v(a)), !p) {
                    p = !0;
                    return;
                }
                n(a);
            }
        };
        let f = !1;
        const w = [
            W(t, "click", (a)=>{
                f || (f = !0, setTimeout(()=>{
                    f = !1;
                }, 0), e(a));
            }, {
                passive: !0,
                capture: i
            }),
            W(t, "pointerdown", (a)=>{
                const m = x(o);
                p = !v(a) && !!(m && !a.composedPath().includes(m));
            }, {
                passive: !0
            }),
            s && W(t, "blur", (a)=>{
                setTimeout(()=>{
                    const m = x(o);
                    let b = t.document.activeElement;
                    for(; b?.shadowRoot;)b = b.shadowRoot.activeElement;
                    b?.tagName === "IFRAME" && !m?.contains(t.document.activeElement) && n(a);
                }, 0);
            }, {
                passive: !0
            })
        ].filter(Boolean), y = ()=>w.forEach((a)=>a());
        return r ? {
            stop: y,
            cancel: ()=>{
                p = !1;
            },
            trigger: (a)=>{
                p = !0, e(a), p = !1;
            }
        } : y;
    };
    function oe() {
        const o = S(!1), n = D();
        return n && K(()=>{
            o.value = !0;
        }, n), o;
    }
    function O(o) {
        const n = oe();
        return E(()=>(n.value, !!o()));
    }
    We = function(o, n, l = {}) {
        const { window: t = M, ...u } = l;
        let i;
        const s = O(()=>t && "MutationObserver" in t), r = ()=>{
            i && (i.disconnect(), i = void 0);
        }, p = E(()=>{
            const e = R(o), f = N(e).map(x).filter(X);
            return new Set(f);
        }), v = z(p, (e)=>{
            r(), s.value && e.size && (i = new MutationObserver(n), e.forEach((f)=>i.observe(f, u)));
        }, {
            immediate: !0,
            flush: "post"
        }), c = ()=>i?.takeRecords(), d = ()=>{
            v(), r();
        };
        return H(d), {
            isSupported: s,
            stop: d,
            takeRecords: c
        };
    };
    const ne = Symbol("vueuse-ssr-width");
    function ie() {
        const o = J() ? U(ne, null) : null;
        return typeof o == "number" ? o : void 0;
    }
    se = function(o, n = {}) {
        const { window: l = M, ssrWidth: t = ie() } = n, u = O(()=>l && "matchMedia" in l && typeof l.matchMedia == "function"), i = S(typeof t == "number"), s = S(), r = S(!1), p = (v)=>{
            r.value = v.matches;
        };
        return te(()=>{
            if (i.value) {
                i.value = !u.value;
                const v = R(o).split(",");
                r.value = v.some((c)=>{
                    const d = c.includes("not all"), e = c.match(/\(\s*min-width:\s*(-?\d+(?:\.\d*)?[a-z]+\s*)\)/), f = c.match(/\(\s*max-width:\s*(-?\d+(?:\.\d*)?[a-z]+\s*)\)/);
                    let w = !!(e || f);
                    return e && w && (w = t >= $(e[1])), f && w && (w = t <= $(f[1])), d ? !w : w;
                });
                return;
            }
            u.value && (s.value = l.matchMedia(R(o)), r.value = s.value.matches);
        }), W(s, "change", p, {
            passive: !0
        }), E(()=>r.value);
    };
    function A(o, n = {}) {
        const { controls: l = !1, navigator: t = _ } = n, u = O(()=>t && "permissions" in t), i = S(), s = typeof o == "string" ? {
            name: o
        } : o, r = S(), p = ()=>{
            var c, d;
            r.value = (c = (d = i.value) === null || d === void 0 ? void 0 : d.state) !== null && c !== void 0 ? c : "prompt";
        };
        W(i, "change", p, {
            passive: !0
        });
        const v = Q(async ()=>{
            if (u.value) {
                if (!i.value) try {
                    i.value = await t.permissions.query(s);
                } catch  {
                    i.value = void 0;
                } finally{
                    p();
                }
                if (l) return Z(i.value);
            }
        });
        return v(), l ? {
            state: r,
            isSupported: u,
            query: v
        } : r;
    }
    Ee = function(o = {}) {
        const { navigator: n = _, read: l = !1, source: t, copiedDuring: u = 1500, legacy: i = !1 } = o, s = O(()=>n && "clipboard" in n), r = A("clipboard-read"), p = A("clipboard-write"), v = E(()=>s.value || i), c = S(""), d = S(!1), e = S(!1), f = G(()=>d.value = !1, u, {
            immediate: !1
        });
        let w = 0;
        async function y() {
            let g = !(s.value && T(r.value));
            if (!g) try {
                c.value = await n.clipboard.readText();
            } catch  {
                g = !0;
            }
            g && (c.value = C());
        }
        v.value && l && W([
            "copy",
            "cut"
        ], y, {
            passive: !0
        });
        async function a(g) {
            const h = g ?? R(t);
            if (v.value && h != null) {
                e.value = !0;
                let I = !(s.value && T(p.value));
                if (!I) try {
                    const P = m(h);
                    await n.clipboard.write([
                        P
                    ]);
                } catch  {
                    I = !0;
                }
                if (I) if (typeof h == "string") c.value = h, b(h);
                else {
                    const P = ++w, B = await h();
                    B != null && P === w && (c.value = B, b(B));
                }
                d.value = !0, f.start(), e.value = !1;
            }
        }
        function m(g) {
            return typeof g == "string" ? (c.value = g, new ClipboardItem({
                "text/plain": g
            })) : new ClipboardItem({
                "text/plain": g().then((h = "")=>(c.value = h, new Blob([
                        h
                    ], {
                        type: "text/plain"
                    })))
            });
        }
        function b(g) {
            const h = document.createElement("textarea");
            h.value = g, h.style.position = "absolute", h.style.opacity = "0", h.setAttribute("readonly", ""), document.body.appendChild(h), h.select(), document.execCommand("copy"), h.remove();
        }
        function C() {
            var g, h, I;
            return (g = (h = document) === null || h === void 0 || (I = h.getSelection) === null || I === void 0 || (I = I.call(h)) === null || I === void 0 ? void 0 : I.toString()) !== null && g !== void 0 ? g : "";
        }
        function T(g) {
            return g === "granted" || g === "prompt";
        }
        return {
            copyPending: V(e),
            isSupported: v,
            text: V(c),
            copied: V(d),
            copy: a
        };
    };
    ae = function(o, n, l = {}) {
        const { window: t = M, ...u } = l;
        let i;
        const s = O(()=>t && "ResizeObserver" in t), r = ()=>{
            i && (i.disconnect(), i = void 0);
        }, p = E(()=>{
            const d = R(o);
            return Array.isArray(d) ? d.map((e)=>x(e)) : [
                x(d)
            ];
        }), v = z(p, (d)=>{
            if (r(), s.value && t) {
                i = new ResizeObserver(n);
                for (const e of d)e instanceof Element && i.observe(e, u);
            }
        }, {
            immediate: !0,
            flush: "post"
        }), c = ()=>{
            r(), v();
        };
        return H(c), {
            isSupported: s,
            stop: c
        };
    };
    Me = function(o, n = {
        width: 0,
        height: 0
    }, l = {}) {
        const { window: t = M, box: u = "content-box" } = l, i = E(()=>{
            var e;
            return (e = x(o)) === null || e === void 0 || (e = e.namespaceURI) === null || e === void 0 ? void 0 : e.includes("svg");
        }), s = S(n.width), r = S(n.height), { stop: p } = ae(o, ([e])=>{
            const f = u === "border-box" ? e.borderBoxSize : u === "content-box" ? e.contentBoxSize : e.devicePixelContentBoxSize;
            if (t && i.value) {
                const w = x(o);
                if (w) {
                    const y = w.getBoundingClientRect();
                    s.value = y.width, r.value = y.height;
                }
            } else if (f) {
                const w = N(f);
                s.value = w.reduce((y, { inlineSize: a })=>y + a, 0), r.value = w.reduce((y, { blockSize: a })=>y + a, 0);
            } else s.value = e.contentRect.width, r.value = e.contentRect.height;
        }, l);
        function v() {
            const e = x(o);
            if (e && "offsetWidth" in e) if (u === "content-box" && t) {
                const f = t.getComputedStyle(e), w = Number.parseFloat(f.paddingLeft) + Number.parseFloat(f.paddingRight), y = Number.parseFloat(f.paddingTop) + Number.parseFloat(f.paddingBottom), a = Number.parseFloat(f.borderLeftWidth) + Number.parseFloat(f.borderRightWidth), m = Number.parseFloat(f.borderTopWidth) + Number.parseFloat(f.borderBottomWidth);
                s.value = Math.max(0, e.offsetWidth - w - a), r.value = Math.max(0, e.offsetHeight - y - m);
            } else s.value = e.offsetWidth, r.value = e.offsetHeight;
            else e && (s.value = n.width, r.value = n.height);
        }
        L(v);
        const c = z(()=>x(o), (e)=>{
            e ? v() : (s.value = 0, r.value = 0);
        });
        function d() {
            p(), c();
        }
        return {
            width: s,
            height: r,
            stop: d
        };
    };
    Ce = function(o = {}) {
        const { window: n = M, initialWidth: l = Number.POSITIVE_INFINITY, initialHeight: t = Number.POSITIVE_INFINITY, listenOrientation: u = !0, includeScrollbar: i = !0, type: s = "inner" } = o, r = S(l), p = S(t), v = ()=>{
            if (n) if (s === "outer") r.value = n.outerWidth, p.value = n.outerHeight;
            else if (s === "visual" && n.visualViewport) {
                const { width: d, height: e, scale: f } = n.visualViewport;
                r.value = Math.round(d * f), p.value = Math.round(e * f);
            } else i ? (r.value = n.innerWidth, p.value = n.innerHeight) : (r.value = n.document.documentElement.clientWidth, p.value = n.document.documentElement.clientHeight);
        };
        v(), L(v);
        const c = {
            passive: !0
        };
        if (W("resize", v, c), n && s === "visual" && n.visualViewport && W(n.visualViewport, "resize", v, c), u) {
            const d = se("(orientation: portrait)");
            z(d, ()=>v());
        }
        return {
            width: r,
            height: p
        };
    };
});
export { W as a, Me as b, Ce as c, se as d, Ee as e, ae as f, Ie as o, We as u, __tla };
