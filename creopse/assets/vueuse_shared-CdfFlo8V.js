import { i as R, __tla as __tla_0 } from "./ckeditor_ckeditor5-vue-9LXOQAWp.js";
let ie, W, ee, ne, te, re, k, l, oe, ae, se, ce;
let __tla = Promise.all([
    (()=>{
        try {
            return __tla_0;
        } catch  {}
    })()
]).then(async ()=>{
    const { computed: E, customRef: G, effectScope: N, getCurrentInstance: b, getCurrentScope: w, hasInjectionContext: P, inject: S, isReactive: U, isRef: V, nextTick: C, onBeforeMount: $, onBeforeUnmount: q, onMounted: O, onScopeDispose: x, onUnmounted: z, provide: H, reactive: J, readonly: K, ref: F, shallowReadonly: h, shallowRef: y, toRef: Q, toRefs: X, toValue: m, unref: Y, watch: T, watchEffect: Z } = await R("vue");
    W = function(e, o) {
        return w() ? (x(e, o), !0) : !1;
    };
    let v;
    v = new WeakMap;
    ee = (...e)=>{
        var o;
        const t = e[0], n = (o = b()) === null || o === void 0 ? void 0 : o.proxy, i = n ?? w();
        if (i == null && !P()) throw new Error("injectLocal must be called in setup");
        return i && v.has(i) && t in v.get(i) ? v.get(i)[t] : S(...e);
    };
    k = typeof window < "u" && typeof document < "u";
    typeof WorkerGlobalScope < "u" && globalThis instanceof WorkerGlobalScope;
    let D;
    D = Object.prototype.toString;
    te = (e)=>D.call(e) === "[object Object]";
    l = ()=>{};
    function I(e, o) {
        function t(...n) {
            return new Promise((i, a)=>{
                Promise.resolve(e(()=>o.apply(this, n), {
                    fn: o,
                    thisArg: this,
                    args: n
                })).then(i).catch(a);
            });
        }
        return "cancel" in e && Object.assign(t, {
            cancel: e.cancel,
            flush: e.flush,
            isPending: e.isPending
        }), t;
    }
    function M(e, o = {}) {
        let t, n, i = l, a = l;
        const r = y(!1), s = (c)=>{
            clearTimeout(c), i(), i = l;
        };
        let u;
        return Object.assign((c)=>{
            const g = m(e), f = m(o.maxWait);
            return t && s(t), g <= 0 || f !== void 0 && f <= 0 ? (n && (s(n), n = void 0), r.value = !1, Promise.resolve(c())) : (r.value = !0, new Promise((d, j)=>{
                i = o.rejectOnCancel ? j : d, a = d, u = c, f && !n && (n = setTimeout(()=>{
                    t && s(t), n = void 0, r.value = !1, d(u());
                }, f)), t = setTimeout(()=>{
                    n && s(n), n = void 0, r.value = !1, d(c());
                }, g);
            }));
        }, {
            cancel: ()=>{
                t && (s(t), t = void 0), n && (s(n), n = void 0), r.value = !1, a = l;
            },
            flush: ()=>{
                if (r.value) {
                    t && (clearTimeout(t), t = void 0), n && (clearTimeout(n), n = void 0), r.value = !1;
                    const c = a;
                    i = l, a = l, c(u());
                }
            },
            isPending: h(r)
        });
    }
    ne = function(e) {
        let o;
        function t() {
            return o || (o = e()), o;
        }
        return t.reset = async ()=>{
            const n = o;
            o = void 0, n && await n;
        }, t;
    };
    oe = function(e) {
        return e.endsWith("rem") ? Number.parseFloat(e) * 16 : Number.parseFloat(e);
    };
    ie = function(e) {
        return Array.isArray(e) ? e : [
            e
        ];
    };
    function _(e) {
        return b();
    }
    function A(e, o = 200, t = {}) {
        return I(M(o, t), e);
    }
    function L(e, o = 200, t = {}) {
        const n = F(m(e)), i = A(()=>{
            n.value = e.value;
        }, o, t);
        return T(e, ()=>i()), h(n);
    }
    re = L;
    ae = function(e, o = !0, t) {
        _() ? O(e, t) : o ? e() : C(e);
    };
    se = function(e, o, t = {}) {
        const { immediate: n = !0, immediateCallback: i = !1 } = t, a = y(!1);
        let r;
        function s() {
            r && (clearTimeout(r), r = void 0);
        }
        function u() {
            a.value = !1, s();
        }
        function p(...c) {
            i && e(), s(), a.value = !0, r = setTimeout(()=>{
                a.value = !1, r = void 0, e(...c);
            }, m(o));
        }
        return n && (a.value = !0, k && p()), W(u), {
            isPending: h(a),
            start: p,
            stop: u
        };
    };
    ce = function(e, o, t) {
        return T(e, o, {
            ...t,
            immediate: !0
        });
    };
});
export { ie as a, W as b, ee as c, ne as d, te as e, re as f, k as i, l as n, oe as p, ae as t, se as u, ce as w, __tla };
