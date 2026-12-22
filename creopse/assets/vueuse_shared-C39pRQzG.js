import { i as S } from "./federation-runtime-BDVg5427.js";
let ue, g, te, ie, ne, oe, ce, se, b, f, ae, re, le, fe;
let __tla = (async ()=>{
    const { computed: B, customRef: E, effectScope: G, getCurrentInstance: T, getCurrentScope: j, hasInjectionContext: C, inject: I, isReactive: U, isReadonly: $, isRef: O, nextTick: F, onBeforeMount: q, onBeforeUnmount: z, onMounted: k, onScopeDispose: x, onUnmounted: H, provide: J, reactive: K, readonly: Q, ref: A, shallowReadonly: v, shallowRef: w, toRef: X, toRefs: Y, toValue: d, unref: Z, watch: y, watchEffect: ee } = await S("vue");
    g = function(e, t) {
        return j() ? (x(e, t), !0) : !1;
    };
    let h;
    h = new WeakMap;
    te = (...e)=>{
        var t;
        const n = e[0], o = (t = T()) === null || t === void 0 ? void 0 : t.proxy, a = o ?? j();
        if (a == null && !C()) throw new Error("injectLocal must be called in setup");
        return a && h.has(a) && n in h.get(a) ? h.get(a)[n] : I(...e);
    };
    b = typeof window < "u" && typeof document < "u";
    typeof WorkerGlobalScope < "u" && globalThis instanceof WorkerGlobalScope;
    let W;
    ne = (e)=>e != null;
    W = Object.prototype.toString;
    oe = (e)=>W.call(e) === "[object Object]";
    f = ()=>{};
    function D(e, t) {
        function n(...o) {
            return new Promise((a, r)=>{
                Promise.resolve(e(()=>t.apply(this, o), {
                    fn: t,
                    thisArg: this,
                    args: o
                })).then(a).catch(r);
            });
        }
        return "cancel" in e && Object.assign(n, {
            cancel: e.cancel,
            flush: e.flush,
            isPending: e.isPending
        }), n;
    }
    function M(e, t = {}) {
        let n, o, a = f, r = f;
        const i = w(!1), s = (u)=>{
            clearTimeout(u), a(), a = f;
        };
        let c;
        return Object.assign((u)=>{
            const R = d(e), m = d(t.maxWait);
            return n && s(n), R <= 0 || m !== void 0 && m <= 0 ? (o && (s(o), o = void 0), i.value = !1, Promise.resolve(u())) : (i.value = !0, new Promise((p, P)=>{
                a = t.rejectOnCancel ? P : p, r = p, c = u, m && !o && (o = setTimeout(()=>{
                    n && s(n), o = void 0, i.value = !1, p(c());
                }, m)), n = setTimeout(()=>{
                    o && s(o), o = void 0, i.value = !1, p(u());
                }, R);
            }));
        }, {
            cancel: ()=>{
                n && (s(n), n = void 0), o && (s(o), o = void 0), i.value = !1, r = f;
            },
            flush: ()=>{
                if (i.value) {
                    n && (clearTimeout(n), n = void 0), o && (clearTimeout(o), o = void 0), i.value = !1;
                    const u = r;
                    a = f, r = f, u(c());
                }
            },
            isPending: v(i)
        });
    }
    ie = function(e) {
        let t;
        function n() {
            return t || (t = e()), t;
        }
        return n.reset = async ()=>{
            const o = t;
            t = void 0, o && await o;
        }, n;
    };
    ae = function(e) {
        return e.endsWith("rem") ? Number.parseFloat(e) * 16 : Number.parseFloat(e);
    };
    re = function(e) {
        return Array.isArray(e) ? e : [
            e
        ];
    };
    function _(e) {
        return T();
    }
    function L(e, t = 200, n = {}) {
        return D(M(t, n), e);
    }
    function N(e, t = 200, n = {}) {
        const o = A(d(e)), a = L(()=>{
            o.value = e.value;
        }, t, n);
        return y(e, ()=>a()), v(o);
    }
    se = N;
    ue = function(e, t = !0, n) {
        _() ? k(e, n) : t ? e() : F(e);
    };
    ce = function(e, t = 1e3, n = {}) {
        const { immediate: o = !0, immediateCallback: a = !1 } = n;
        let r = null;
        const i = w(!1);
        function s() {
            r && (clearInterval(r), r = null);
        }
        function c() {
            i.value = !1, s();
        }
        function l() {
            const u = d(t);
            u <= 0 || (i.value = !0, a && e(), s(), i.value && (r = setInterval(e, u)));
        }
        return o && b && l(), (O(t) || typeof t == "function") && g(y(t, ()=>{
            i.value && b && l();
        })), g(c), {
            isActive: v(i),
            pause: c,
            resume: l
        };
    };
    le = function(e, t, n = {}) {
        const { immediate: o = !0, immediateCallback: a = !1 } = n, r = w(!1);
        let i;
        function s() {
            i && (clearTimeout(i), i = void 0);
        }
        function c() {
            r.value = !1, s();
        }
        function l(...u) {
            a && e(), s(), r.value = !0, i = setTimeout(()=>{
                r.value = !1, i = void 0, e(...u);
            }, d(t));
        }
        return o && (r.value = !0, b && l()), g(c), {
            isPending: v(r),
            start: l,
            stop: c
        };
    };
    fe = function(e, t, n) {
        return y(e, t, {
            ...n,
            immediate: !0
        });
    };
})();
export { ue as a, g as b, te as c, ie as d, ne as e, oe as f, ce as g, se as h, b as i, f as n, ae as p, re as t, le as u, fe as w, __tla };
