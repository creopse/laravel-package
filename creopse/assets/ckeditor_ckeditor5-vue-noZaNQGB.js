import { s as Ie } from "./originjs_vite-plugin-federation-DDIHa9Ih.js";
import { g as x, a as Me, b as Ne, c as Le, d as Ke, e as Se, i as Fe, f as Pe, u as We, h as $e, l as xe } from "./ckeditor_ckeditor5-integrations-common-DVqnHFhW.js";
import { d as pe } from "./lodash-es-DCTpQg3n.js";
let mt, Te, te, kt, jt, pt, ge, Ut;
let __tla = (async ()=>{
    const ce = {}, Z = {
        vue: {
            get: ()=>()=>K(new URL("__federation_shared_vue-DnR0Di-H.js", import.meta.url).href),
            import: !0
        },
        pinia: {
            get: ()=>()=>K(new URL("__federation_shared_pinia-DBXtImD6.js", import.meta.url).href),
            import: !0
        },
        react: {
            get: ()=>()=>K(new URL("__federation_shared_react-BM3d1QwG.js", import.meta.url).href),
            import: !0
        },
        "react-dom": {
            get: ()=>()=>K(new URL("__federation_shared_react-dom-BkgwHnDn.js", import.meta.url).href),
            import: !0
        },
        zustand: {
            get: ()=>()=>K(new URL("__federation_shared_zustand-Bi2bS24U.js", import.meta.url).href),
            import: !0
        },
        ckeditor5: {
            get: ()=>()=>K(new URL("__federation_shared_ckeditor5-BuTkKNkq.js", import.meta.url).href),
            import: !0
        },
        "@ckeditor/ckeditor5-vue": {
            get: ()=>()=>K(new URL("__federation_shared_@ckeditor/ckeditor5-vue-BXLWloJe.js", import.meta.url).href),
            import: !0
        }
    }, z = Object.create(null);
    ge = async function(e, r = "default") {
        return z[e] ? new Promise((t)=>t(z[e])) : await ze(e, r) || qe(e);
    };
    async function K(e) {
        return ce[e] ??= import(e).then(async (m)=>{
            await m.__tla;
            return m;
        }), ce[e];
    }
    async function ze(e, r) {
        let t = null;
        if (globalThis?.__federation_shared__?.[r]?.[e]) {
            const o = globalThis.__federation_shared__[r][e], n = Z[e]?.requiredVersion;
            if (!!n) {
                const i = Object.keys(o).find((u)=>Ie(u, n));
                i && (t = await (await o[i].get())());
            } else {
                const i = Object.keys(o)[0];
                t = await (await o[i].get())();
            }
        }
        if (t) return ye(t, e);
    }
    async function qe(e) {
        if (Z[e]?.import) {
            let r = await (await Z[e].get())();
            return ye(r, e);
        }
    }
    function ye(e, r) {
        return typeof e.default == "function" ? (Object.keys(e).forEach((t)=>{
            t !== "default" && (e.default[t] = e[t]);
        }), z[r] = e.default, e.default) : (e.default && (e = Object.assign({}, e.default, e)), z[r] = e, e);
    }
    const fe = await ge("vue"), { Fragment: He, computed: S, createBlock: H, createCommentVNode: Ge, createElementBlock: Re, createVNode: ve, defineComponent: $, getCurrentInstance: he, markRaw: _e, mergeModels: q, mergeProps: Qe, nextTick: Ye, onActivated: Je, onBeforeUnmount: oe, onDeactivated: Xe, onMounted: De, onUnmounted: Ze, openBlock: F, ref: h, renderList: et, renderSlot: tt, resolveDynamicComponent: ot, shallowReadonly: J, toValue: y, unref: O, useModel: ee, version: nt, watch: I, watchEffect: G } = await ge("vue");
    var rt = $e("vue", {
        version: "9.0.1",
        frameworkVersion: nt
    });
    function we(e) {
        return Fe(e.licenseKey) ? e : Pe(e, [
            rt
        ]);
    }
    function ne() {
        const e = h(!1);
        return oe(()=>{
            e.value = !0;
        }), e;
    }
    var at = 'Reporting errors that escape a running editor requires CKEditor 5 in version 49+ or a nightly build. The "error" event will only report a failure to create an editor.';
    function it() {
        switch(Se("49.0.0")){
            case null:
                console.warn('Cannot find the "CKEDITOR_VERSION" in the "window" scope.');
                break;
            case -1:
                console.warn("The <CKEditor> component requires using CKEditor 5 in version 49+ or nightly build.");
        }
    }
    function ke(e, r, t) {
        I(e, (o, n, l)=>{
            if (!o) return;
            const i = r();
            if (typeof i.onEditorError != "function") {
                console.warn(at);
                return;
            }
            l(i.onEditorError(({ error: u, source: d })=>{
                d === o && t(u, o);
            }));
        }, {
            flush: "post"
        });
    }
    function ut(e, r) {
        I(e, (t)=>{
            if (!t) return;
            const { document: o } = t.editing.view;
            o.on("focus", (n)=>r("focus", n, t)), o.on("blur", (n)=>r("blur", n, t)), r("ready", t), t.once("destroy", ()=>{
                r("destroy", t);
            });
        }, {
            flush: "post"
        });
    }
    var lt = 300;
    function st({ disableTwoWayDataBinding: e, emit: r, instance: t, model: o }) {
        const n = h(), l = ne();
        function i(u, d = null) {
            const v = n.value = u.data.get();
            r("update:modelValue", v, d, u), r("input", v, d, u);
        }
        return I(o, (u)=>{
            t.value && u !== n.value && t.value.data.set(u);
        }), I(t, (u, d, v)=>{
            if (!u) return;
            const _ = pe((T)=>{
                y(e) || l.value || i(u, T);
            }, lt, {
                leading: !0
            });
            u.model.document.on("change:data", _), u.once("destroy", ()=>{
                _.cancel();
            }), v(()=>{
                _.cancel();
            });
        }), {
            lastEditorData: n,
            assignEditorDataToModel: i
        };
    }
    var me = "Lock from Vue integration (@ckeditor/ckeditor5-vue)";
    function Ce(e, r) {
        G(()=>{
            const t = y(e), o = !!y(r);
            t && dt(t, o);
        }, {
            flush: "sync"
        });
    }
    function dt(e, r) {
        r ? e.enableReadOnlyMode(me) : e.disableReadOnlyMode(me);
    }
    function ct(e) {
        return !e.editorName || e.editorName === "ClassicEditor";
    }
    function ft({ Editor: e, config: r, defaultElementName: t }) {
        return S(()=>{
            const o = y(r);
            if (!ct(y(e))) {
                var n, l, i;
                const u = (n = (l = o.roots) === null || l === void 0 || (l = l.main) === null || l === void 0 ? void 0 : l.element) !== null && n !== void 0 ? n : (i = o.root) === null || i === void 0 ? void 0 : i.element;
                if (u) return u;
            }
            return y(t);
        });
    }
    function vt(e, r) {
        let t = null, o = null;
        I(e, (l)=>{
            var i;
            const u = y(r), d = l == null || (i = l.ui) === null || i === void 0 ? void 0 : i.element;
            d && u && d.previousSibling === u && (t = d, o = document.createTextNode(""), u.after(o));
        }, {
            flush: "sync"
        });
        const n = ()=>{
            o && t && y(r).after(o, t);
        };
        Xe(n), Je(n), Ze(()=>o?.remove());
    }
    function Ae(e) {
        if (typeof HTMLElement < "u" && e instanceof HTMLElement) throw new Error("An HTMLElement cannot be used as an editor element definition. Please pass a string or an object definition.");
        return typeof e != "object" || e === null ? {
            name: e
        } : e;
    }
    let Oe;
    Oe = $({
        __name: "DynamicElement",
        props: {
            definition: {
                default: null
            }
        },
        setup (e, { expose: r }) {
            const t = e, o = h();
            r({
                elementRef: o
            });
            const n = S(()=>{
                var l;
                return Ae((l = t.definition) !== null && l !== void 0 ? l : "div");
            });
            return (l, i)=>(F(), H(ot(n.value.name), Qe({
                    ref_key: "elementRef",
                    ref: o
                }, n.value.attributes, {
                    class: n.value.classes,
                    style: n.value.styles
                }), null, 16, [
                    "class",
                    "style"
                ]));
        }
    });
    mt = $({
        name: "CKEditor",
        __name: "Ckeditor",
        props: q({
            editor: {},
            config: {
                default: ()=>({})
            },
            disabled: {
                type: Boolean,
                default: !1
            },
            disableTwoWayDataBinding: {
                type: Boolean,
                default: !1
            },
            tagName: {
                default: "div"
            }
        }, {
            modelValue: {
                type: String,
                default: ""
            },
            modelModifiers: {}
        }),
        emits: q([
            "ready",
            "destroy",
            "blur",
            "focus",
            "input",
            "update:modelValue",
            "error"
        ], [
            "update:modelValue"
        ]),
        setup (e, { expose: r, emit: t }) {
            const o = ee(e, "modelValue"), n = e, l = t, i = he(), u = ()=>{
                var E;
                return !!(!(i == null || (E = i.vnode.props) === null || E === void 0) && E.onError);
            }, d = h(), v = h(), _ = ne(), { lastEditorData: T } = st({
                disableTwoWayDataBinding: ()=>n.disableTwoWayDataBinding,
                model: o,
                emit: l,
                instance: v
            }), U = ft({
                Editor: ()=>n.editor,
                config: ()=>n.config,
                defaultElementName: ()=>n.tagName
            });
            return it(), ut(v, l), Ce(v, ()=>n.disabled), vt(v, ()=>{
                var E;
                return (E = d.value) === null || E === void 0 ? void 0 : E.elementRef;
            }), ke(v, ()=>n.editor, (E, C)=>{
                u() || console.error(E), l("error", E, {
                    phase: "runtime",
                    editor: C
                });
            }), r({
                instance: v,
                lastEditorData: T
            }), De(async ()=>{
                const E = x();
                let C = we({
                    ...n.config
                }), b = o.value;
                o.value && (C = Me(C, o.value, !0));
                try {
                    var p;
                    const R = (p = d.value) === null || p === void 0 ? void 0 : p.elementRef;
                    if (!R) throw new Error("Editor element is not available. Make sure the component is mounted.");
                    const L = await (E.elementConfigAttachment ? n.editor.create(Ne(n.editor, R, C)) : n.editor.create(R, C));
                    if (_.value) {
                        await L.destroy();
                        return;
                    }
                    o.value !== b && L.data.set(o.value), v.value = _e(L);
                } catch (R) {
                    if (_.value) return;
                    u() || console.error(R), l("error", R, {
                        phase: "initialization"
                    });
                }
            }), oe(async ()=>{
                const E = v.value;
                E && (v.value = void 0, await E.destroy());
            }), (E, C)=>(F(), H(Oe, {
                    ref_key: "editorElementRef",
                    ref: d,
                    definition: O(U)
                }, null, 8, [
                    "definition"
                ]));
        }
    });
    te = $({
        name: "CkeditorElement",
        __name: "CkeditorElement",
        props: {
            editor: {
                default: null
            },
            element: {
                default: "toolbar"
            }
        },
        setup (e) {
            const r = e, t = h();
            return G((o)=>{
                var n, l;
                const i = r.editor, u = t.value;
                if (!i || !u) return;
                const d = r.element === "menuBar" ? (n = i.ui.view.menuBarView) === null || n === void 0 ? void 0 : n.element : (l = i.ui.view.toolbar) === null || l === void 0 ? void 0 : l.element;
                d && (u.appendChild(d), o(()=>{
                    u.contains(d) && u.removeChild(d);
                }));
            }, {
                flush: "post"
            }), (o, n)=>(F(), Re("div", {
                    ref_key: "uiRef",
                    ref: t
                }, null, 512));
        }
    });
    let bt;
    bt = "$rootEditableOptions";
    Te = $({
        name: "CkeditorMultiRootEditable",
        __name: "MultiRootEditorEditable",
        props: {
            id: {
                default: void 0
            },
            rootName: {},
            editor: {
                default: null
            },
            editableOptions: {
                default: null
            }
        },
        setup (e) {
            const r = e, t = h(), o = S(()=>{
                var i, u;
                return (i = (u = r.editor) === null || u === void 0 ? void 0 : u.model.document.getRoot(r.rootName)) !== null && i !== void 0 ? i : null;
            }), n = S(()=>{
                var i;
                const u = o.value;
                return u ? {
                    ...(i = r.editableOptions) !== null && i !== void 0 ? i : u.getAttribute(bt)
                } : null;
            }), l = S(()=>{
                var i, u;
                const d = n.value;
                if (!d) return null;
                const v = Ae((i = d.element) !== null && i !== void 0 ? i : {
                    name: "div"
                });
                return {
                    ...v,
                    attributes: {
                        ...v.attributes,
                        id: (u = r.id) !== null && u !== void 0 ? u : r.rootName
                    }
                };
            });
            return G((i)=>{
                var u;
                const d = r.editor, v = o.value, _ = n.value, T = (u = t.value) === null || u === void 0 ? void 0 : u.elementRef;
                if (!d || !v || !_ || !T) return;
                d.ui.getEditableElement(r.rootName) && d.detachEditable(v);
                const U = d.ui.view.createEditable(r.rootName, T, _.label);
                U.isInlineRoot = !d.model.schema.checkChild(v, "$block"), d.ui.addEditable(U, _.placeholder), d.editing.view.forceRender(), i(()=>{
                    d.state !== "destroyed" && d.model.document.getRoot(r.rootName) === v && d.detachEditable(v);
                });
            }, {
                flush: "post"
            }), (i, u)=>l.value ? (F(), H(Oe, {
                    key: 0,
                    ref_key: "editorElementRef",
                    ref: t,
                    definition: l.value
                }, null, 8, [
                    "definition"
                ])) : Ge("", !0);
        }
    });
    var Et = 300, X = "The editor was destroyed before it became ready.";
    pt = function(e) {
        const r = ne(), t = h();
        ke(t, ()=>be(e.editor), (a, s)=>{
            re(a, {
                phase: "runtime",
                editor: s
            });
        });
        const o = h(V(y(e.data))), n = h(B(y(e.rootsAttributes), o.value)), l = h(Object.keys(o.value)), i = h(!1), u = h(), d = h();
        let v = [];
        Ce(t, ()=>y(e.disabled)), I(()=>y(e.data), (a)=>{
            t.value && u.value && N(a, u.value) || ae(V(a));
        }, {
            deep: !0
        }), I(()=>y(e.rootsAttributes), (a)=>{
            const s = W(a), c = B(a, o.value), f = t.value ? _t(n.value, c, o.value) : c, g = !!t.value && !N(f, s);
            if (t.value && d.value && N(f, d.value)) {
                g && (Q(f), P(null, t.value));
                return;
            }
            Q(f), g && P(null, t.value);
        }, {
            deep: !0
        }), I([
            o,
            n
        ], ()=>{
            const a = t.value;
            !a || !i.value || (i.value = !1, U(a));
        }, {
            deep: !0,
            flush: "post"
        }), I(t, async (a, s, c)=>{
            var f;
            if (!a) return;
            let g = !0;
            const m = a, M = m.model.document, w = m.editing.view.document, A = pe((D)=>{
                b(m, D);
            }, Et, {
                leading: !0
            }), k = (D)=>C(m, D, A), ue = (D, j)=>p(m, D, j), le = (D, j)=>R(m, D, j), se = (D)=>{
                var j;
                return (j = e.onFocus) === null || j === void 0 ? void 0 : j.call(e, D, m);
            }, de = (D)=>{
                var j;
                return (j = e.onBlur) === null || j === void 0 ? void 0 : j.call(e, D, m);
            }, Be = ()=>{
                var D;
                A.cancel(), (D = e.onDestroy) === null || D === void 0 || D.call(e, m);
            };
            M.on("change:data", k), m.on("addRoot", ue), m.on("detachRoot", le), w.on("focus", se), w.on("blur", de), m.once("destroy", Be), c(()=>{
                g = !1, M.off("change:data", k), m.off("addRoot", ue), m.off("detachRoot", le), w.off("focus", se), w.off("blur", de), A.cancel();
            }), await Ye();
            !g || r.value || t.value !== m || ((f = e.onReady) === null || f === void 0 || f.call(e, m), Ve(m));
        }, {
            flush: "post"
        }), De(_), oe(async ()=>{
            const a = t.value;
            Y(new Error(X)), a && (t.value = void 0, Ee(a), await a.destroy());
        });
        async function _() {
            const a = V(o.value), s = W(n.value);
            try {
                const c = await T(be(e.editor), a, s);
                if (r.value) {
                    Y(new Error(X)), Ee(c), await c.destroy();
                    return;
                }
                t.value = _e(c), N(o.value, a) && N(n.value, s) || U(c), E(c);
            } catch (c) {
                Y(c);
                if (r.value) return;
                re(c, {
                    phase: "initialization"
                });
            }
        }
        async function T(a, s, c) {
            let f = Le(c, {
                ...y(e.config)
            });
            f = we(f);
            const { initialData: g, ...m } = Ke(s, f), M = x(), w = a;
            return await (M.elementConfigAttachment ? w.create({
                ...m,
                initialData: g
            }) : w.create(g, m));
        }
        function U(a) {
            const s = V(o.value), c = B(n.value, s), f = a.getFullData(), g = B(a.getRootsAttributes(), f), { addedKeys: m, removedKeys: M } = Dt(f, s), w = Object.keys(s).filter((k)=>f[k] !== void 0 && f[k] !== s[k]), A = Object.keys(c).filter((k)=>f[k] !== void 0 && !N(g[k], c[k]));
            n.value = c, a.model.change((k)=>{
                gt(a, m, s, c), yt(a, M), w.length && Rt(a, w, s), A.length && ht(a, k, A, c);
            });
        }
        function E(a) {
            o.value = V(a.getFullData()), n.value = B(a.getRootsAttributes(), o.value), l.value = Object.keys(o.value);
        }
        function C(a, s, c) {
            var f;
            c(s), (f = e.onChange) === null || f === void 0 || f.call(e, s, a);
        }
        function b(a, s) {
            if (y(e.disableTwoWayDataBinding) || r.value) return;
            const c = V(a.getFullData()), f = B(a.getRootsAttributes(), c), g = !N(o.value, c), m = !N(n.value, f);
            o.value = c, n.value = f, l.value = Object.keys(c), u.value = V(c), d.value = W(f), g && L(s, a), m && P(s, a);
        }
        function p(a, s, c) {
            const f = c.rootName;
            y(e.disableTwoWayDataBinding) || (o.value = {
                ...o.value,
                [f]: a.getData({
                    rootName: f
                })
            }, n.value = B({
                ...n.value,
                [f]: a.getRootAttributes(f)
            }, o.value), L(s, a), P(s, a)), l.value = wt([
                ...l.value,
                f
            ]);
        }
        function R(a, s, c) {
            const f = c.rootName;
            if (!y(e.disableTwoWayDataBinding)) {
                const g = {
                    ...o.value
                }, m = {
                    ...n.value
                };
                delete g[f], delete m[f], o.value = g, n.value = m, L(s, a), P(s, a);
            }
            l.value = l.value.filter((g)=>g !== f);
        }
        function L(a, s) {
            var c;
            u.value = V(o.value), (c = e.onUpdateData) === null || c === void 0 || c.call(e, V(o.value), a, s);
        }
        function P(a, s) {
            var c;
            d.value = W(n.value), (c = e.onUpdateRootsAttributes) === null || c === void 0 || c.call(e, W(n.value), a, s);
        }
        function re(a, s) {
            e.onError ? e.onError(a, s) : console.error(a);
        }
        function ae(a) {
            i.value = !0, o.value = V(a), n.value = B(n.value, o.value), t.value || (l.value = Object.keys(o.value));
        }
        function Q(a) {
            i.value = !0, n.value = B(a, o.value);
        }
        async function Ue({ name: a, data: s = "", attributes: c = {}, editableOptions: f, ...g }) {
            const m = await ie(), M = x();
            m.model.change(()=>{
                const w = {
                    ...c,
                    ...f && {
                        $rootEditableOptions: f
                    }
                };
                for (const k of Object.keys(w))m.registerRootAttribute(k);
                let A = {
                    isUndoable: !0,
                    ...g
                };
                M.rootsConfigEntry ? A = {
                    ...A,
                    initialData: s,
                    modelAttributes: w
                } : A = {
                    ...A,
                    data: s,
                    attributes: w
                }, m.addRoot(a, A);
            });
        }
        async function je(a) {
            const s = await ie();
            s.model.change(()=>{
                s.detachRoot(a, !0);
            });
        }
        function ie() {
            return t.value ? Promise.resolve(t.value) : r.value ? Promise.reject(new Error(X)) : new Promise((a, s)=>{
                v.push({
                    resolve: a,
                    reject: s
                });
            });
        }
        function Ve(a) {
            v.forEach(({ resolve: s })=>s(a)), v = [];
        }
        function Y(a) {
            v.forEach(({ reject: s })=>s(a)), v = [];
        }
        return {
            instance: t,
            roots: l,
            data: o,
            rootsAttributes: n,
            setData: ae,
            setRootsAttributes: Q,
            addRoot: Ue,
            removeRoot: je
        };
    };
    function be(e) {
        return typeof e == "function" && "create" in e ? e : y(e);
    }
    function gt(e, r, t, o) {
        const n = x();
        for (const l of r){
            const i = {
                ...e.model.document.getRoot(l) && e.getRootAttributes(l),
                ...o[l]
            }, u = t[l];
            for (const v of Object.keys(i))e.registerRootAttribute(v);
            let d = {
                isUndoable: !0
            };
            n.rootsConfigEntry ? d = {
                ...d,
                initialData: u,
                modelAttributes: i
            } : d = {
                ...d,
                data: u,
                attributes: i
            }, e.addRoot(l, d);
        }
    }
    function yt(e, r) {
        for (const t of r)e.detachRoot(t, !0);
    }
    function Rt(e, r, t) {
        const o = r.reduce((n, l)=>({
                ...n,
                [l]: t[l]
            }), Object.create(null));
        e.data.set(o, {
            suppressErrorInCollaboration: !0
        });
    }
    function ht(e, r, t, o) {
        for (const n of t){
            const l = o[n];
            for (const u of Object.keys(l))e.registerRootAttribute(u);
            const i = e.model.document.getRoot(n);
            i && r.setAttributes(l, i);
        }
    }
    function Ee(e) {
        const r = (t)=>{
            t.name && !e.editing.view.getDomRoot(t.name) && e.editing.view.attachDomRoot(document.createElement("div"), t.name);
        };
        Object.values(e.ui.view.editables).forEach(r);
    }
    function B(e, r) {
        const t = e ?? {};
        return Object.keys(r).reduce((o, n)=>(o[n] = {
                ...t[n]
            }, o), Object.create(null));
    }
    function _t(e, r, t) {
        return Object.keys(t).reduce((o, n)=>(o[n] = {
                ...e[n],
                ...r[n]
            }, o), Object.create(null));
    }
    function V(e) {
        return {
            ...e
        };
    }
    function W(e) {
        return Object.keys(e ?? {}).reduce((r, t)=>(r[t] = {
                ...e[t]
            }, r), Object.create(null));
    }
    function Dt(e, r) {
        const t = Object.keys(e), o = Object.keys(r);
        return {
            addedKeys: o.filter((n)=>!t.includes(n)),
            removedKeys: t.filter((n)=>!o.includes(n))
        };
    }
    function N(e, r) {
        return JSON.stringify(e) === JSON.stringify(r);
    }
    function wt(e) {
        return [
            ...new Set(e)
        ];
    }
    kt = $({
        name: "CkeditorMultiRoot",
        __name: "CkeditorMultiRoot",
        props: q({
            editor: {},
            config: {
                default: ()=>({})
            },
            disabled: {
                type: Boolean,
                default: !1
            },
            disableTwoWayDataBinding: {
                type: Boolean,
                default: !1
            }
        }, {
            modelValue: {
                default: ()=>({})
            },
            modelModifiers: {},
            rootsAttributes: {
                default: ()=>({})
            },
            rootsAttributesModifiers: {}
        }),
        emits: q([
            "ready",
            "destroy",
            "blur",
            "focus",
            "input",
            "update:modelValue",
            "update:rootsAttributes",
            "error",
            "change"
        ], [
            "update:modelValue",
            "update:rootsAttributes"
        ]),
        setup (e, { expose: r, emit: t }) {
            const o = ee(e, "modelValue"), n = ee(e, "rootsAttributes"), l = e, i = t, u = he(), d = ()=>{
                var b;
                return !!(!(u == null || (b = u.vnode.props) === null || b === void 0) && b.onError);
            }, { instance: v, roots: _, data: T, rootsAttributes: U, addRoot: E, removeRoot: C } = pt({
                editor: ()=>l.editor,
                config: ()=>l.config,
                data: o,
                rootsAttributes: n,
                disabled: ()=>l.disabled,
                disableTwoWayDataBinding: ()=>l.disableTwoWayDataBinding,
                onReady: (b)=>i("ready", b),
                onDestroy: (b)=>i("destroy", b),
                onFocus: (b, p)=>i("focus", b, p),
                onBlur: (b, p)=>i("blur", b, p),
                onChange: (b, p)=>i("change", b, p),
                onUpdateData: (b, p, R)=>{
                    i("update:modelValue", b, p, R), i("input", b, p, R);
                },
                onUpdateRootsAttributes: (b, p, R)=>{
                    i("update:rootsAttributes", b, p, R);
                },
                onError: (b, p)=>{
                    d() || console.error(b), i("error", b, p);
                }
            });
            return r({
                instance: v,
                roots: _,
                data: T,
                rootsAttributes: U,
                addRoot: E,
                removeRoot: C
            }), (b, p)=>tt(b.$slots, "default", {
                    editor: O(v),
                    roots: O(_),
                    data: O(T),
                    attributes: O(U),
                    rootsAttributes: O(U),
                    addRoot: O(E),
                    removeRoot: O(C)
                }, ()=>[
                        ve(te, {
                            editor: O(v),
                            element: "menuBar"
                        }, null, 8, [
                            "editor"
                        ]),
                        ve(te, {
                            editor: O(v)
                        }, null, 8, [
                            "editor"
                        ]),
                        (F(!0), Re(He, null, et(O(_), (R)=>(F(), H(Te, {
                                id: R,
                                key: R,
                                "root-name": R,
                                editor: O(v)
                            }, null, 8, [
                                "id",
                                "root-name",
                                "editor"
                            ]))), 128))
                    ]);
        }
    });
    var Ct = (e)=>{
        const r = h(null), t = h(null), o = h(null), n = S(()=>r.value !== null);
        return G(async ()=>{
            const l = We();
            r.value = l, o.value = null, t.value = null;
            const i = ()=>r.value !== l;
            try {
                const u = await e();
                i() || (o.value = u);
            } catch (u) {
                console.error(u), i() || (t.value = u);
            } finally{
                i() || (r.value = null);
            }
        }), {
            loading: J(n),
            data: J(o),
            error: J(t)
        };
    };
    Ut = function(e) {
        return Ct(()=>xe(y(e)));
    };
    if (!fe.version || !fe.version.startsWith("3.")) throw new Error("The CKEditor plugin works only with Vue 3+. For more information, please refer to https://ckeditor.com/docs/ckeditor5/latest/builds/guides/integration/frameworks/vuejs-v3.html");
    jt = {
        install (e) {
            e.component("Ckeditor", mt), e.component("CkeditorElement", te), e.component("CkeditorMultiRoot", kt), e.component("CkeditorMultiRootEditable", Te);
        }
    };
})();
export { mt as C, Te as M, te as a, kt as b, jt as c, pt as d, ge as i, Ut as u, __tla };
