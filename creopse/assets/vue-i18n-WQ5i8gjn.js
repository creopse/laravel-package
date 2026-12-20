import { i as Vt, __tla as __tla_0 } from "./ckeditor_ckeditor5-vue-noZaNQGB.js";
import { D as xt, u as q, c as wt, a as ke, b as he, N as V, i as Pe, A as Ut, g as Wt, s as jt, p as z, t as Q, d as Ce, C as Yt, M as De, e as Ae, f as Me, h as Ve, n as xe, j as Ht, k as $t, l as Gt, r as Bt, m as Xt, o as Kt, q as Jt, v as qt, w as zt, x as Qt } from "./intlify_core-base-0iDgRF5z.js";
import { e as R, x as D, m as Zt, h as T, d as F, f as k, a as E, b as y, c as C, g as we, i as W, y as te, k as x, z as Z, j as Qe, r as en, l as B, u as ie } from "./intlify_shared-DtXn95w8.js";
import { c as tn } from "./intlify_message-compiler-CTfpcXXh.js";
let jn, ge;
let __tla = Promise.all([
    (()=>{
        try {
            return __tla_0;
        } catch  {}
    })()
]).then(async ()=>{
    const { Fragment: Ze, Text: nn, computed: G, createVNode: an, defineComponent: fe, effectScope: rn, getCurrentInstance: ln, getCurrentScope: sn, h: ne, inject: on, isRef: cn, onMounted: un, onScopeDispose: et, ref: fn, shallowRef: mn, watch: ee } = await Vt("vue"), _n = "11.5.2";
    function gn() {
        typeof __INTLIFY_PROD_DEVTOOLS__ != "boolean" && (ie().__INTLIFY_PROD_DEVTOOLS__ = !1);
    }
    const L = {
        UNEXPECTED_RETURN_TYPE: Yt,
        INVALID_ARGUMENT: 25,
        MUST_BE_CALL_SETUP_TOP: 26,
        NOT_INSTALLED: 27,
        REQUIRED_VALUE: 28,
        INVALID_VALUE: 29,
        NOT_INSTALLED_WITH_PROVIDE: 31,
        UNEXPECTED_ERROR: 32,
        NOT_AVAILABLE_COMPOSITION_IN_LEGACY: 34
    };
    function S(e, ...n) {
        return tn(e, null, void 0);
    }
    const se = D("__translateVNode"), Ue = D("__resolveTranslate"), oe = D("__datetimeParts"), ce = D("__numberParts"), dn = D("__setPluralRules"), bn = D("__injectWithOption"), j = D("__dispose");
    let tt = null;
    {
        const e = ie().__VUE_INSTANCE_SETTERS__;
        y(e) && e.push((n)=>{
            tt = n;
        });
    }
    function w(e) {
        return !!en(e);
    }
    function X(e) {
        if (!T(e) || Pe(e)) return e;
        for(const n in e)if (Qe(e, n)) if (!n.includes(".")) T(e[n]) && X(e[n]);
        else {
            const r = n.split("."), o = r.length - 1;
            let c = e, u = !1;
            for(let l = 0; l < o; l++){
                if (r[l] === "__proto__") throw new Error(`unsafe key: ${r[l]}`);
                if (r[l] in c || (c[r[l]] = F()), !T(c[r[l]])) {
                    u = !0;
                    break;
                }
                if (Pe(c[r[l]]) && Ut.includes(r[l + 1])) {
                    u = !0;
                    break;
                }
                c = c[r[l]];
            }
            u || (c[r[o]] = e[n], delete e[n]);
            const s = c[r[o]];
            T(s) && X(s);
        }
        return e;
    }
    function nt(e, n) {
        const { messages: r, __i18n: o, messageResolver: c, flatJson: u } = n, s = C(r) ? r : y(o) ? F() : {
            [e]: F()
        };
        if (y(o) && o.forEach((l)=>{
            if ("locale" in l && "resource" in l) {
                const { locale: i, resource: m } = l;
                if (i) {
                    if (w(i)) return;
                    s[i] = x(s, i) || F(), Z(m, s[i]);
                } else Z(m, s);
            } else E(l) && Z(JSON.parse(l), s);
        }), c == null && u) for(const l in s)Qe(s, l) && X(s[l]);
        return s;
    }
    function at(e) {
        return e.type;
    }
    function En(e, n, r) {
        let o = T(n.messages) ? n.messages : F();
        "__i18nGlobal" in r && (o = nt(e.locale.value, {
            messages: o,
            __i18n: r.__i18nGlobal
        }));
        const c = Object.keys(o);
        if (c.length && c.forEach((u)=>{
            e.mergeLocaleMessage(u, o[u]);
        }), T(n.datetimeFormats)) {
            const u = Object.keys(n.datetimeFormats);
            u.length && u.forEach((s)=>{
                e.mergeDateTimeFormat(s, n.datetimeFormats[s]);
            });
        }
        if (T(n.numberFormats)) {
            const u = Object.keys(n.numberFormats);
            u.length && u.forEach((s)=>{
                e.mergeNumberFormat(s, n.numberFormats[s]);
            });
        }
    }
    function We(e) {
        return an(nn, null, e, 0);
    }
    function me() {
        return tt ?? ln();
    }
    function rt(e) {
        return e.scope;
    }
    function pn(e, n) {
        const r = rt(e);
        r.active ? r.run(()=>et(n)) : n();
    }
    const je = "__INTLIFY_META__", Ye = ()=>[], vn = ()=>!1;
    let He = 0;
    function $e(e) {
        return ((n, r, o, c)=>e(r, o, me() || void 0, c));
    }
    const On = ()=>{
        const e = me();
        let n = null;
        return e && (n = at(e)[je]) ? {
            [je]: n
        } : null;
    };
    function ue(e = {}) {
        const { __root: n, __injectWithOption: r } = e, o = n === void 0, c = e.flatJson, u = te ? fn : mn;
        let s = k(e.inheritLocale) ? e.inheritLocale : !0;
        const l = u(n && s ? n.locale.value : E(e.locale) ? e.locale : xt), i = u(n && s ? n.fallbackLocale.value : E(e.fallbackLocale) || y(e.fallbackLocale) || C(e.fallbackLocale) || e.fallbackLocale === !1 ? e.fallbackLocale : l.value), m = u(nt(l.value, e)), g = u(C(e.datetimeFormats) ? e.datetimeFormats : {
            [l.value]: {}
        }), b = u(C(e.numberFormats) ? e.numberFormats : {
            [l.value]: {}
        });
        let N = n ? n.missingWarn : k(e.missingWarn) || we(e.missingWarn) ? e.missingWarn : !0, O = n ? n.fallbackWarn : k(e.fallbackWarn) || we(e.fallbackWarn) ? e.fallbackWarn : !0, I = n ? n.fallbackRoot : k(e.fallbackRoot) ? e.fallbackRoot : !0, h = !!e.fallbackFormat, U = W(e.missing) ? e.missing : null, K = W(e.missing) ? $e(e.missing) : null, Y = W(e.postTranslation) ? e.postTranslation : null, ae = n ? n.warnHtmlMessage : k(e.warnHtmlMessage) ? e.warnHtmlMessage : !0, H = e.escapeParameter == null ? !!n && n.escapeParameter : !!e.escapeParameter;
        const de = n ? n.modifiers : C(e.modifiers) ? e.modifiers : {};
        let J = e.pluralRules || n && n.pluralRules, _;
        _ = (()=>{
            o && Ce(null);
            const t = {
                version: _n,
                locale: l.value,
                fallbackLocale: i.value,
                messages: m.value,
                modifiers: de,
                pluralRules: J,
                missing: K === null ? void 0 : K,
                missingWarn: N,
                fallbackWarn: O,
                fallbackFormat: h,
                unresolving: !0,
                postTranslation: Y === null ? void 0 : Y,
                warnHtmlMessage: ae,
                escapeParameter: H,
                messageResolver: e.messageResolver,
                messageCompiler: e.messageCompiler,
                __meta: {
                    framework: "vue"
                }
            };
            t.datetimeFormats = g.value, t.numberFormats = b.value;
            const a = wt(t);
            return o && Ce(a), a;
        })(), q(_, l.value, i.value);
        function ot() {
            return [
                l.value,
                i.value,
                m.value,
                g.value,
                b.value
            ];
        }
        const be = G({
            get: ()=>l.value,
            set: (t)=>{
                _.locale = t, l.value = t;
            }
        });
        function re(t) {
            o || (_.fallbackContext = Wt());
            try {
                return t();
            } finally{
                o || (_.fallbackContext = void 0);
            }
        }
        function Ee(t) {
            re(()=>q(_, l.value, t));
        }
        const pe = G({
            get: ()=>i.value,
            set: (t)=>{
                i.value = t, _.fallbackLocale = i.value, Ee(i.value);
            }
        }), ct = G(()=>m.value), ut = G(()=>g.value), it = G(()=>b.value);
        function ft() {
            return W(Y) ? Y : null;
        }
        function mt(t) {
            Y = t, _.postTranslation = t;
        }
        function _t() {
            return U;
        }
        function gt(t) {
            K = W(t) ? $e(t) : null, U = W(t) ? t : null, _.missing = K;
        }
        const A = (t, a, f, d, v, M)=>{
            ot();
            let P;
            try {
                __INTLIFY_PROD_DEVTOOLS__ && jt(On()), P = re(()=>t(_));
            } finally{
                __INTLIFY_PROD_DEVTOOLS__;
            }
            if (f !== "translate exists" && B(P) && P === V || f === "translate exists" && !P) {
                const [$, le, Fe] = a();
                return n && I ? d(n) : v($);
            } else {
                if (M(P)) return P;
                throw S(L.UNEXPECTED_RETURN_TYPE);
            }
        };
        function ve(t, a, f) {
            if (!a) return Reflect.apply(Q, null, [
                t,
                ...f
            ]);
            const d = t;
            try {
                return d.processor = Le, Reflect.apply(Q, null, [
                    d,
                    ...f
                ]);
            } finally{
                d.processor = null;
            }
        }
        function Oe(t, a, f = !1) {
            return A((d)=>ve(d, f, [
                    t,
                    {},
                    R({}, a, {
                        default: !1
                    })
                ]), ()=>[
                    t,
                    a
                ], "translate", (d)=>d[Ue](t, a, f), ()=>V, (d)=>f ? y(d) : E(d));
        }
        function Ie(t) {
            return H && !k(t.escapeParameter) ? R({}, t, {
                escapeParameter: !0
            }) : t;
        }
        function Re(t, a) {
            if (!n || !I) return V;
            const [, f, d] = t;
            if (!h && !E(f) && !E(d) && !(C(d) && d.default != null)) return V;
            const [v, M] = z(...t);
            if (!(E(M.default) || M.default === !0 || M.default !== !1 && h) || M.resolvedMessage) return V;
            const P = Oe(v, Ie(M), a);
            if (P !== V) return P;
            const $ = _.missing, le = $ ? (Fe, At, Se, ...Mt)=>Se === v ? void 0 : $(Fe, At, Se, ...Mt) : null;
            _.missing = le;
            try {
                return re(()=>ve(_, a, [
                        v,
                        {},
                        R({}, M, {
                            missingWarn: !1,
                            fallbackWarn: !1
                        })
                    ]));
            } finally{
                _.missing === le && (_.missing = $);
            }
        }
        function Te(...t) {
            const a = Re(t, !1);
            return a !== V ? a : A((f)=>Reflect.apply(Q, null, [
                    f,
                    ...t
                ]), ()=>z(...t), "translate", (f)=>{
                if (!H) return Reflect.apply(f.t, f, [
                    ...t
                ]);
                const [d, v] = z(...t);
                return Reflect.apply(f.t, f, [
                    d,
                    {},
                    Ie(v)
                ]);
            }, (f)=>f, (f)=>E(f));
        }
        function dt(...t) {
            const [a, f, d] = t;
            if (d && !T(d)) throw S(L.INVALID_ARGUMENT);
            return Te(a, f, R({
                resolvedMessage: !0
            }, d || {}));
        }
        function bt(...t) {
            return A((a)=>Reflect.apply(Me, null, [
                    a,
                    ...t
                ]), ()=>Ae(...t), "datetime format", (a)=>Reflect.apply(a.d, a, [
                    ...t
                ]), ()=>De, (a)=>E(a) || y(a));
        }
        function Et(...t) {
            return A((a)=>Reflect.apply(xe, null, [
                    a,
                    ...t
                ]), ()=>Ve(...t), "number format", (a)=>Reflect.apply(a.n, a, [
                    ...t
                ]), ()=>De, (a)=>E(a) || y(a));
        }
        function pt(t) {
            return t.map((a)=>E(a) || B(a) || k(a) ? We(String(a)) : a);
        }
        const Le = {
            normalize: pt,
            interpolate: (t)=>t,
            type: "vnode"
        };
        function vt(...t) {
            const a = Re(t, !0);
            return a !== V ? a : A((f)=>{
                let d;
                const v = f;
                try {
                    v.processor = Le, d = Reflect.apply(Q, null, [
                        v,
                        ...t
                    ]);
                } finally{
                    v.processor = null;
                }
                return d;
            }, ()=>z(...t), "translate", (f)=>f[se](...t), (f)=>[
                    We(f)
                ], (f)=>y(f));
        }
        function Ot(...t) {
            return A((a)=>Reflect.apply(xe, null, [
                    a,
                    ...t
                ]), ()=>Ve(...t), "number format", (a)=>a[ce](...t), Ye, (a)=>E(a) || y(a));
        }
        function It(...t) {
            return A((a)=>Reflect.apply(Me, null, [
                    a,
                    ...t
                ]), ()=>Ae(...t), "datetime format", (a)=>a[oe](...t), Ye, (a)=>E(a) || y(a));
        }
        function Rt(t) {
            J = t, _.pluralRules = J;
        }
        function Ne(t, a) {
            const f = ye(t), d = _.messageResolver(f, a);
            return d === null ? x(f, a) : d;
        }
        function Tt(t, a) {
            return A(()=>{
                if (!t) return !1;
                const f = E(a) ? a : l.value, d = E(a) ? [
                    f
                ] : _.localeFallbacker(_, i.value, f);
                for(let v = 0; v < d.length; v++)if (Ht(Ne(d[v], t))) return !0;
                return !1;
            }, ()=>[
                    t
                ], "translate exists", (f)=>Reflect.apply(f.te, f, [
                    t,
                    a
                ]), vn, (f)=>k(f));
        }
        function Lt(t) {
            let a = null;
            const f = _.localeFallbacker(_, i.value, l.value);
            for(let d = 0; d < f.length; d++){
                const v = Ne(f[d], t);
                if (v != null) {
                    a = v;
                    break;
                }
            }
            return a;
        }
        function Nt(t) {
            const a = Lt(t);
            return a ?? (n && I ? n.tm(t) || {} : {});
        }
        function ye(t) {
            return x(m.value, t) || {};
        }
        function yt(t, a) {
            w(t) || (c && X(a), m.value[t] = a, _.messages = m.value);
        }
        function Ft(t, a) {
            w(t) || (m.value[t] = x(m.value, t) || {}, c && X(a), Z(a, m.value[t]), _.messages = m.value);
        }
        function St(t) {
            return x(g.value, t) || {};
        }
        function kt(t, a) {
            w(t) || (g.value[t] = a, _.datetimeFormats = g.value, ke(_, t, a));
        }
        function ht(t, a) {
            w(t) || (g.value[t] = R(x(g.value, t) || {}, a), _.datetimeFormats = g.value, ke(_, t, a));
        }
        function Pt(t) {
            return x(b.value, t) || {};
        }
        function Ct(t, a) {
            w(t) || (b.value[t] = a, _.numberFormats = b.value, he(_, t, a));
        }
        function Dt(t, a) {
            w(t) || (b.value[t] = R(x(b.value, t) || {}, a), _.numberFormats = b.value, he(_, t, a));
        }
        He++, ee(i, ()=>Ee(i.value), {
            deep: !0,
            flush: "sync"
        }), n && te && (ee(n.locale, (t)=>{
            s && (l.value = t, _.locale = t, q(_, l.value, i.value));
        }), ee(n.fallbackLocale, (t)=>{
            s && (i.value = t, _.fallbackLocale = i.value, q(_, l.value, i.value));
        }));
        const p = {
            id: He,
            locale: be,
            fallbackLocale: pe,
            get inheritLocale () {
                return s;
            },
            set inheritLocale (t){
                s = t, t && n && (be.value = n.locale.value, pe.value = n.fallbackLocale.value);
            },
            get availableLocales () {
                return Object.keys(m.value).sort();
            },
            messages: ct,
            get modifiers () {
                return de;
            },
            get pluralRules () {
                return J || {};
            },
            get isGlobal () {
                return o;
            },
            get missingWarn () {
                return N;
            },
            set missingWarn (t){
                N = t, _.missingWarn = N;
            },
            get fallbackWarn () {
                return O;
            },
            set fallbackWarn (t){
                O = t, _.fallbackWarn = O;
            },
            get fallbackRoot () {
                return I;
            },
            set fallbackRoot (t){
                I = t;
            },
            get fallbackFormat () {
                return h;
            },
            set fallbackFormat (t){
                h = t, _.fallbackFormat = h;
            },
            get warnHtmlMessage () {
                return ae;
            },
            set warnHtmlMessage (t){
                ae = t, _.warnHtmlMessage = t;
            },
            get escapeParameter () {
                return H;
            },
            set escapeParameter (t){
                H = t, _.escapeParameter = t;
            },
            t: Te,
            getLocaleMessage: ye,
            setLocaleMessage: yt,
            mergeLocaleMessage: Ft,
            getPostTranslationHandler: ft,
            setPostTranslationHandler: mt,
            getMissingHandler: _t,
            setMissingHandler: gt,
            [dn]: Rt
        };
        return p.datetimeFormats = ut, p.numberFormats = it, p.rt = dt, p.te = Tt, p.tm = Nt, p.d = bt, p.n = Et, p.getDateTimeFormat = St, p.setDateTimeFormat = kt, p.mergeDateTimeFormat = ht, p.getNumberFormat = Pt, p.setNumberFormat = Ct, p.mergeNumberFormat = Dt, p[bn] = r, p[se] = vt, p[oe] = It, p[ce] = Ot, p[Ue] = Oe, p;
    }
    const _e = {
        tag: {
            type: [
                String,
                Object
            ]
        },
        locale: {
            type: String
        },
        scope: {
            type: String,
            validator: (e)=>e === "parent" || e === "global",
            default: "parent"
        },
        i18n: {
            type: Object
        }
    };
    function In({ slots: e }, n) {
        return n.length === 1 && n[0] === "default" ? (e.default ? e.default() : []).reduce((r, o)=>[
                ...r,
                ...o.type === Ze ? o.children : [
                    o
                ]
            ], []) : n.reduce((r, o)=>{
            const c = e[o];
            return c && (r[o] = c()), r;
        }, F());
    }
    function lt() {
        return Ze;
    }
    const Ge = fe({
        name: "i18n-t",
        props: R({
            keypath: {
                type: String,
                required: !0
            },
            plural: {
                type: [
                    Number,
                    String
                ],
                validator: (e)=>B(e) || !isNaN(e)
            }
        }, _e),
        setup (e, n) {
            const { slots: r, attrs: o } = n, c = e.i18n || ge({
                useScope: e.scope,
                __useComponent: !0
            });
            return ()=>{
                const u = ()=>{
                    const i = Object.keys(r).filter((b)=>b[0] !== "_"), m = F();
                    e.locale && (m.locale = e.locale), e.plural !== void 0 && (m.plural = E(e.plural) ? +e.plural : e.plural);
                    const g = In(n, i);
                    return c[se](e.keypath, g, m);
                }, s = R(F(), o), l = E(e.tag) || T(e.tag) ? e.tag : lt();
                return T(l) ? ne(l, s, {
                    default: u
                }) : ne(l, s, u());
            };
        }
    });
    function Rn(e) {
        return y(e) && !E(e[0]);
    }
    function st(e, n, r, o) {
        const { slots: c, attrs: u } = n;
        return ()=>{
            const s = ()=>{
                const m = {
                    part: !0
                };
                let g = F();
                e.locale && (m.locale = e.locale), E(e.format) ? m.key = e.format : T(e.format) && (E(e.format.key) && (m.key = e.format.key), g = Object.keys(e.format).reduce((O, I)=>r.includes(I) ? R(F(), O, {
                        [I]: e.format[I]
                    }) : O, F()));
                const b = o(e.value, m, g);
                let N = [
                    m.key
                ];
                return y(b) ? N = b.map((O, I)=>{
                    const h = c[O.type], U = h ? h({
                        [O.type]: O.value,
                        index: I,
                        parts: b
                    }) : [
                        O.value
                    ];
                    return Rn(U) && (U[0].key = `${O.type}-${I}`), U;
                }) : E(b) && (N = [
                    b
                ]), N;
            }, l = R(F(), u), i = E(e.tag) || T(e.tag) ? e.tag : lt();
            return T(i) ? ne(i, l, {
                default: s
            }) : ne(i, l, s());
        };
    }
    const Be = fe({
        name: "i18n-n",
        props: R({
            value: {
                type: Number,
                required: !0
            },
            format: {
                type: [
                    String,
                    Object
                ]
            }
        }, _e),
        setup (e, n) {
            const r = e.i18n || ge({
                useScope: e.scope,
                __useComponent: !0
            });
            return st(e, n, $t, (...o)=>r[ce](...o));
        }
    });
    function Tn(e, n) {
        const r = e;
        if (e.mode === "composition") return r.__getInstance(n) || e.global;
        {
            const o = r.__getInstance(n);
            return o != null ? o.__composer || o : e.global.__composer;
        }
    }
    function Ln(e) {
        const n = (s)=>{
            const { instance: l, value: i } = s;
            if (!l || !l.$) throw S(L.UNEXPECTED_ERROR);
            const m = Tn(e, l.$), g = Xe(i);
            return [
                Reflect.apply(m.t, m, [
                    ...Ke(g)
                ]),
                m
            ];
        };
        return {
            created: (s, l)=>{
                const [i, m] = n(l);
                if (te) {
                    const g = rt(l.instance.$);
                    g.active && (s.__i18nWatcher = g.run(()=>ee(m.locale, ()=>{
                            l.instance && l.instance.$forceUpdate();
                        })));
                }
                s.__composer = m, s.textContent = i;
            },
            unmounted: (s)=>{
                te && s.__i18nWatcher && (s.__i18nWatcher(), s.__i18nWatcher = void 0, delete s.__i18nWatcher), s.__composer && (s.__composer = void 0, delete s.__composer);
            },
            beforeUpdate: (s, { value: l })=>{
                if (s.__composer) {
                    const i = s.__composer, m = Xe(l);
                    s.textContent = Reflect.apply(i.t, i, [
                        ...Ke(m)
                    ]);
                }
            },
            getSSRProps: (s)=>{
                const [l] = n(s);
                return {
                    textContent: l
                };
            }
        };
    }
    function Xe(e) {
        if (E(e)) return {
            path: e
        };
        if (C(e)) {
            if (!("path" in e)) throw S(L.REQUIRED_VALUE, "path");
            return e;
        } else throw S(L.INVALID_VALUE);
    }
    function Ke(e) {
        const { path: n, locale: r, args: o, choice: c, plural: u } = e, s = {}, l = o || {};
        return E(r) && (s.locale = r), B(c) && (s.plural = c), B(u) && (s.plural = u), [
            n,
            l,
            s
        ];
    }
    function Nn(e, n, ...r) {
        const o = C(r[0]) ? r[0] : {};
        (!k(o.globalInstall) || o.globalInstall) && ([
            Ge.name,
            "I18nT"
        ].forEach((c)=>e.component(c, Ge)), [
            Be.name,
            "I18nN"
        ].forEach((c)=>e.component(c, Be)), [
            ze.name,
            "I18nD"
        ].forEach((c)=>e.component(c, ze))), e.directive("t", Ln(n));
    }
    const yn = D("global-vue-i18n");
    jn = function(e = {}) {
        const n = k(e.globalInjection) ? e.globalInjection : !0, r = new Map, [o, c] = Fn(e), u = D("");
        function s(g) {
            return r.get(g) || null;
        }
        function l(g, b) {
            r.set(g, b);
        }
        function i(g) {
            r.delete(g);
        }
        const m = {
            get mode () {
                return "composition";
            },
            install (g, ...b) {
                if (g.__VUE_I18N_SYMBOL__ = u, g.provide(g.__VUE_I18N_SYMBOL__, m), C(b[0])) {
                    const I = b[0];
                    m.__composerExtend = I.__composerExtend, m.__vueI18nExtend = I.__vueI18nExtend;
                }
                let N = null;
                n && (N = An(g, m.global)), Nn(g, m, ...b);
                const O = g.unmount;
                g.unmount = ()=>{
                    N && N(), m.dispose(), O();
                };
            },
            get global () {
                return c;
            },
            dispose () {
                o.stop();
            },
            __instances: r,
            __getInstance: s,
            __setInstance: l,
            __deleteInstance: i
        };
        return m;
    };
    ge = function(e = {}) {
        const n = me();
        if (n == null) throw S(L.MUST_BE_CALL_SETUP_TOP);
        if (!n.isCE && n.appContext.app != null && !n.appContext.app.__VUE_I18N_SYMBOL__) throw S(L.NOT_INSTALLED);
        const r = Sn(n), o = hn(r), c = at(n), u = kn(e, c);
        if (u === "global") return En(o, e, c), o;
        if (u === "parent") {
            let i = Je(r, n, e.__useComponent);
            return i == null && (i = o), i;
        }
        if (u === "isolated") {
            if (r.mode !== "composition") throw S(L.NOT_AVAILABLE_COMPOSITION_IN_LEGACY);
            const i = r, m = R({}, e);
            m.__root = Je(r, n) || o;
            const g = ue(m);
            return i.__composerExtend && (g[j] = i.__composerExtend(g)), sn() && et(()=>{
                const b = g[j];
                b && (b(), delete g[j]);
            }), g;
        }
        const s = r;
        let l = s.__getInstance(n);
        if (l == null) {
            const i = R({}, e);
            "__i18n" in c && (i.__i18n = c.__i18n), o && (i.__root = o), l = ue(i), s.__composerExtend && (l[j] = s.__composerExtend(l)), s.__setInstance(n, l), Cn(s, n, l);
        }
        return l;
    };
    function Fn(e, n) {
        const r = rn(), o = r.run(()=>ue(e));
        if (o == null) throw S(L.UNEXPECTED_ERROR);
        return [
            r,
            o
        ];
    }
    function Sn(e) {
        const n = on(e.isCE ? yn : e.appContext.app.__VUE_I18N_SYMBOL__);
        if (!n) throw S(e.isCE ? L.NOT_INSTALLED_WITH_PROVIDE : L.UNEXPECTED_ERROR);
        return n;
    }
    function kn(e, n) {
        return Zt(e) ? "__i18n" in n ? "local" : "global" : e.useScope ? e.useScope : "local";
    }
    function hn(e) {
        return e.mode === "composition" ? e.global : e.global.__composer;
    }
    function Je(e, n, r = !1) {
        let o = null;
        const c = n.root;
        let u = Pn(n, r);
        for(; u != null;){
            const s = e;
            if (e.mode === "composition" && (o = s.__getInstance(u)), o != null || c === u) break;
            u = u.parent;
        }
        return o;
    }
    function Pn(e, n = !1) {
        return e == null ? null : n && e.vnode.ctx || e.parent;
    }
    function Cn(e, n, r) {
        un(()=>{}, n), pn(n, ()=>{
            const o = r;
            e.__deleteInstance(n);
            const c = o[j];
            c && (c(), delete o[j]);
        });
    }
    const Dn = [
        "locale",
        "fallbackLocale",
        "availableLocales"
    ], qe = [
        "t",
        "rt",
        "d",
        "n",
        "tm",
        "te"
    ];
    function An(e, n) {
        const r = Object.create(null);
        return Dn.forEach((c)=>{
            const u = Object.getOwnPropertyDescriptor(n, c);
            if (!u) throw S(L.UNEXPECTED_ERROR);
            const s = cn(u.value) ? {
                get () {
                    return u.value.value;
                },
                set (l) {
                    u.value.value = l;
                }
            } : {
                get () {
                    return u.get && u.get();
                }
            };
            Object.defineProperty(r, c, s);
        }), e.config.globalProperties.$i18n = r, qe.forEach((c)=>{
            const u = Object.getOwnPropertyDescriptor(n, c);
            if (!u || !u.value) throw S(L.UNEXPECTED_ERROR);
            Object.defineProperty(e.config.globalProperties, `$${c}`, u);
        }), ()=>{
            delete e.config.globalProperties.$i18n, qe.forEach((c)=>{
                delete e.config.globalProperties[`$${c}`];
            });
        };
    }
    const ze = fe({
        name: "i18n-d",
        props: R({
            value: {
                type: [
                    Number,
                    Date
                ],
                required: !0
            },
            format: {
                type: [
                    String,
                    Object
                ]
            }
        }, _e),
        setup (e, n) {
            const r = e.i18n || ge({
                useScope: e.scope,
                __useComponent: !0
            });
            return st(e, n, Gt, (...o)=>r[oe](...o));
        }
    });
    gn();
    Bt(qt);
    Xt(zt);
    Kt(Qt);
    if (__INTLIFY_PROD_DEVTOOLS__) {
        const e = ie();
        e.__INTLIFY__ = !0, Jt(e.__INTLIFY_DEVTOOLS_GLOBAL_HOOK__);
    }
});
export { jn as c, ge as u, __tla };
