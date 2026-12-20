import { i as F, __tla as __tla_0 } from "./ckeditor_ckeditor5-vue-noZaNQGB.js";
import { a as J, o as fe } from "./evtd-CI_DDEu_.js";
import { i as Ae, d as pe, p as P, e as Ye, a as De } from "./seemly-C6YuW2_Q.js";
import { u as ee, __tla as __tla_1 } from "./css-render_vue3-ssr-WhbbZY5c.js";
import { d as je, u as N, o as _e, i as Ne, __tla as __tla_2 } from "./vooks-DqNyn-nm.js";
import { z as Ue } from "./vdirs-DRH9Xvnd.js";
import { R as Pe } from "./juggle_resize-observer-DB6f1vmu.js";
import { C as qe } from "./css-render-DwGtWWWe.js";
let mn, xn, ht, Se, bn, vn, wn, yn, gn, Me;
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
    })(),
    (()=>{
        try {
            return __tla_2;
        } catch  {}
    })()
]).then(async ()=>{
    const { Fragment: Ke, createTextVNode: Ge, Comment: Je } = await F("vue");
    function ce(n, e, t = "default") {
        const o = e[t];
        if (o === void 0) throw new Error(`[vueuc/${n}]: slot[${t}] is empty.`);
        return o();
    }
    function he(n, e = !0, t = []) {
        return n.forEach((o)=>{
            if (o !== null) {
                if (typeof o != "object") {
                    (typeof o == "string" || typeof o == "number") && t.push(Ge(String(o)));
                    return;
                }
                if (Array.isArray(o)) {
                    he(o, e, t);
                    return;
                }
                if (o.type === Ke) {
                    if (o.children === null) return;
                    Array.isArray(o.children) && he(o.children, e, t);
                } else (o.type !== Je || !e) && t.push(o);
            }
        }), t;
    }
    function me(n, e, t = "default") {
        const o = e[t];
        if (o === void 0) throw new Error(`[vueuc/${n}]: slot[${t}] is empty.`);
        const r = he(o());
        if (r.length === 1) return r[0];
        throw new Error(`[vueuc/${n}]: slot[${t}] should have exactly one child.`);
    }
    let k = null;
    function Be() {
        if (k === null && (k = document.getElementById("v-binder-view-measurer"), k === null)) {
            k = document.createElement("div"), k.id = "v-binder-view-measurer";
            const { style: n } = k;
            n.position = "fixed", n.left = "0", n.right = "0", n.top = "0", n.bottom = "0", n.pointerEvents = "none", n.visibility = "hidden", document.body.appendChild(k);
        }
        return k.getBoundingClientRect();
    }
    function Qe(n, e) {
        const t = Be();
        return {
            top: e,
            left: n,
            height: 0,
            width: 0,
            right: t.width - n,
            bottom: t.height - e
        };
    }
    function re(n) {
        const e = n.getBoundingClientRect(), t = Be();
        return {
            left: e.left - t.left,
            top: e.top - t.top,
            bottom: t.height + t.top - e.bottom,
            right: t.width + t.left - e.right,
            width: e.width,
            height: e.height
        };
    }
    function Ze(n) {
        return n.nodeType === 9 ? null : n.parentNode;
    }
    function We(n) {
        if (n === null) return null;
        const e = Ze(n);
        if (e === null) return null;
        if (e.nodeType === 9) return document;
        if (e.nodeType === 1) {
            const { overflow: t, overflowX: o, overflowY: r } = getComputedStyle(e);
            if (/(auto|scroll|overlay)/.test(t + r + o)) return e;
        }
        return We(e);
    }
    let Re, et, tt, nt, ot, rt, it, lt, st;
    ({ defineComponent: Re, provide: et, ref: tt, inject: nt, getCurrentInstance: ot, onBeforeUnmount: rt } = await F("vue"));
    mn = Re({
        name: "Binder",
        props: {
            syncTargetWithParent: Boolean,
            syncTarget: {
                type: Boolean,
                default: !0
            }
        },
        setup (n) {
            var e;
            et("VBinder", (e = ot()) === null || e === void 0 ? void 0 : e.proxy);
            const t = nt("VBinder", null), o = tt(null), r = (i)=>{
                o.value = i, t && n.syncTargetWithParent && t.setTargetRef(i);
            };
            let s = [];
            const b = ()=>{
                let i = o.value;
                for(; i = We(i), i !== null;)s.push(i);
                for (const g of s)fe("scroll", g, $, !0);
            }, w = ()=>{
                for (const i of s)J("scroll", i, $, !0);
                s = [];
            }, u = new Set, h = (i)=>{
                u.size === 0 && b(), u.has(i) || u.add(i);
            }, p = (i)=>{
                u.has(i) && u.delete(i), u.size === 0 && w();
            }, $ = ()=>{
                Ae(d);
            }, d = ()=>{
                u.forEach((i)=>i());
            }, f = new Set, m = (i)=>{
                f.size === 0 && fe("resize", window, a), f.has(i) || f.add(i);
            }, v = (i)=>{
                f.has(i) && f.delete(i), f.size === 0 && J("resize", window, a);
            }, a = ()=>{
                f.forEach((i)=>i());
            };
            return rt(()=>{
                J("resize", window, a), w();
            }), {
                targetRef: o,
                setTargetRef: r,
                addScrollListener: h,
                removeScrollListener: p,
                addResizeListener: m,
                removeResizeListener: v
            };
        },
        render () {
            return ce("binder", this.$slots);
        }
    });
    ({ defineComponent: it, inject: lt, withDirectives: st } = await F("vue"));
    vn = it({
        name: "Target",
        setup () {
            const { setTargetRef: n, syncTarget: e } = lt("VBinder");
            return {
                syncTarget: e,
                setTargetDirective: {
                    mounted: n,
                    updated: n
                }
            };
        },
        render () {
            const { syncTarget: n, setTargetDirective: e } = this;
            return n ? st(me("follower", this.$slots), [
                [
                    e
                ]
            ]) : me("follower", this.$slots);
        }
    });
    function ve(n, e) {
        console.error(`[vueuc/${n}]: ${e}`);
    }
    const { c: B } = qe(), te = "vueuc-style";
    function be(n) {
        return n & -n;
    }
    class ke {
        constructor(e, t){
            this.l = e, this.min = t;
            const o = new Array(e + 1);
            for(let r = 0; r < e + 1; ++r)o[r] = 0;
            this.ft = o;
        }
        add(e, t) {
            if (t === 0) return;
            const { l: o, ft: r } = this;
            for(e += 1; e <= o;)r[e] += t, e += be(e);
        }
        get(e) {
            return this.sum(e + 1) - this.sum(e);
        }
        sum(e) {
            if (e === void 0 && (e = this.l), e <= 0) return 0;
            const { ft: t, min: o, l: r } = this;
            if (e > r) throw new Error("[FinweckTree.sum]: `i` is larger than length.");
            let s = e * o;
            for(; e > 0;)s += t[e], e -= be(e);
            return s;
        }
        getBound(e) {
            let t = 0, o = this.l;
            for(; o > t;){
                const r = Math.floor((t + o) / 2), s = this.sum(r);
                if (s > e) {
                    o = r;
                    continue;
                } else if (s < e) {
                    if (t === r) return this.sum(t + 1) <= e ? t + 1 : r;
                    t = r;
                } else return r;
            }
            return t;
        }
    }
    function we(n) {
        var e;
        return typeof n == "string" ? document.querySelector(n) : (e = n()) !== null && e !== void 0 ? e : null;
    }
    let ut, at, dt, ft, ct, Q, ge, ie, pt, mt, vt, ye, xe;
    ({ Teleport: ut, h: at, toRef: dt, computed: ft, defineComponent: ct } = await F("vue"));
    ht = ct({
        name: "LazyTeleport",
        props: {
            to: {
                type: [
                    String,
                    Object
                ],
                default: void 0
            },
            disabled: Boolean,
            show: {
                type: Boolean,
                required: !0
            }
        },
        setup (n) {
            return {
                showTeleport: je(dt(n, "show")),
                mergedTo: ft(()=>{
                    const { to: e } = n;
                    return e ?? "body";
                })
            };
        },
        render () {
            return this.showTeleport ? this.disabled ? ce("lazy-teleport", this.$slots) : at(ut, {
                disabled: this.disabled,
                to: this.mergedTo
            }, ce("lazy-teleport", this.$slots)) : null;
        }
    });
    Q = {
        top: "bottom",
        bottom: "top",
        left: "right",
        right: "left"
    };
    ge = {
        start: "end",
        center: "center",
        end: "start"
    };
    ie = {
        top: "height",
        bottom: "height",
        left: "width",
        right: "width"
    };
    pt = {
        "bottom-start": "top left",
        bottom: "top center",
        "bottom-end": "top right",
        "top-start": "bottom left",
        top: "bottom center",
        "top-end": "bottom right",
        "right-start": "top left",
        right: "center left",
        "right-end": "bottom left",
        "left-start": "top right",
        left: "center right",
        "left-end": "bottom right"
    };
    mt = {
        "bottom-start": "bottom left",
        bottom: "bottom center",
        "bottom-end": "bottom right",
        "top-start": "top left",
        top: "top center",
        "top-end": "top right",
        "right-start": "top right",
        right: "center right",
        "right-end": "bottom right",
        "left-start": "top left",
        left: "center left",
        "left-end": "bottom left"
    };
    vt = {
        "bottom-start": "right",
        "bottom-end": "left",
        "top-start": "right",
        "top-end": "left",
        "right-start": "bottom",
        "right-end": "top",
        "left-start": "bottom",
        "left-end": "top"
    };
    ye = {
        top: !0,
        bottom: !1,
        left: !0,
        right: !1
    };
    xe = {
        top: "end",
        bottom: "start",
        left: "end",
        right: "start"
    };
    function bt(n, e, t, o, r, s) {
        if (!r || s) return {
            placement: n,
            top: 0,
            left: 0
        };
        const [b, w] = n.split("-");
        let u = w ?? "center", h = {
            top: 0,
            left: 0
        };
        const p = (f, m, v)=>{
            let a = 0, i = 0;
            const g = t[f] - e[m] - e[f];
            return g > 0 && o && (v ? i = ye[m] ? g : -g : a = ye[m] ? g : -g), {
                left: a,
                top: i
            };
        }, $ = b === "left" || b === "right";
        if (u !== "center") {
            const f = vt[n], m = Q[f], v = ie[f];
            if (t[v] > e[v]) {
                if (e[f] + e[v] < t[v]) {
                    const a = (t[v] - e[v]) / 2;
                    e[f] < a || e[m] < a ? e[f] < e[m] ? (u = ge[w], h = p(v, m, $)) : h = p(v, f, $) : u = "center";
                }
            } else t[v] < e[v] && e[m] < 0 && e[f] > e[m] && (u = ge[w]);
        } else {
            const f = b === "bottom" || b === "top" ? "left" : "top", m = Q[f], v = ie[f], a = (t[v] - e[v]) / 2;
            (e[f] < a || e[m] < a) && (e[f] > e[m] ? (u = xe[f], h = p(v, f, $)) : (u = xe[m], h = p(v, m, $)));
        }
        let d = b;
        return e[b] < t[ie[b]] && e[b] < e[Q[b]] && (d = Q[b]), {
            placement: u !== "center" ? `${d}-${u}` : d,
            left: h.left,
            top: h.top
        };
    }
    function wt(n, e) {
        return e ? mt[n] : pt[n];
    }
    function gt(n, e, t, o, r, s) {
        if (s) switch(n){
            case "bottom-start":
                return {
                    top: `${Math.round(t.top - e.top + t.height)}px`,
                    left: `${Math.round(t.left - e.left)}px`,
                    transform: "translateY(-100%)"
                };
            case "bottom-end":
                return {
                    top: `${Math.round(t.top - e.top + t.height)}px`,
                    left: `${Math.round(t.left - e.left + t.width)}px`,
                    transform: "translateX(-100%) translateY(-100%)"
                };
            case "top-start":
                return {
                    top: `${Math.round(t.top - e.top)}px`,
                    left: `${Math.round(t.left - e.left)}px`,
                    transform: ""
                };
            case "top-end":
                return {
                    top: `${Math.round(t.top - e.top)}px`,
                    left: `${Math.round(t.left - e.left + t.width)}px`,
                    transform: "translateX(-100%)"
                };
            case "right-start":
                return {
                    top: `${Math.round(t.top - e.top)}px`,
                    left: `${Math.round(t.left - e.left + t.width)}px`,
                    transform: "translateX(-100%)"
                };
            case "right-end":
                return {
                    top: `${Math.round(t.top - e.top + t.height)}px`,
                    left: `${Math.round(t.left - e.left + t.width)}px`,
                    transform: "translateX(-100%) translateY(-100%)"
                };
            case "left-start":
                return {
                    top: `${Math.round(t.top - e.top)}px`,
                    left: `${Math.round(t.left - e.left)}px`,
                    transform: ""
                };
            case "left-end":
                return {
                    top: `${Math.round(t.top - e.top + t.height)}px`,
                    left: `${Math.round(t.left - e.left)}px`,
                    transform: "translateY(-100%)"
                };
            case "top":
                return {
                    top: `${Math.round(t.top - e.top)}px`,
                    left: `${Math.round(t.left - e.left + t.width / 2)}px`,
                    transform: "translateX(-50%)"
                };
            case "right":
                return {
                    top: `${Math.round(t.top - e.top + t.height / 2)}px`,
                    left: `${Math.round(t.left - e.left + t.width)}px`,
                    transform: "translateX(-100%) translateY(-50%)"
                };
            case "left":
                return {
                    top: `${Math.round(t.top - e.top + t.height / 2)}px`,
                    left: `${Math.round(t.left - e.left)}px`,
                    transform: "translateY(-50%)"
                };
            default:
                return {
                    top: `${Math.round(t.top - e.top + t.height)}px`,
                    left: `${Math.round(t.left - e.left + t.width / 2)}px`,
                    transform: "translateX(-50%) translateY(-100%)"
                };
        }
        switch(n){
            case "bottom-start":
                return {
                    top: `${Math.round(t.top - e.top + t.height + o)}px`,
                    left: `${Math.round(t.left - e.left + r)}px`,
                    transform: ""
                };
            case "bottom-end":
                return {
                    top: `${Math.round(t.top - e.top + t.height + o)}px`,
                    left: `${Math.round(t.left - e.left + t.width + r)}px`,
                    transform: "translateX(-100%)"
                };
            case "top-start":
                return {
                    top: `${Math.round(t.top - e.top + o)}px`,
                    left: `${Math.round(t.left - e.left + r)}px`,
                    transform: "translateY(-100%)"
                };
            case "top-end":
                return {
                    top: `${Math.round(t.top - e.top + o)}px`,
                    left: `${Math.round(t.left - e.left + t.width + r)}px`,
                    transform: "translateX(-100%) translateY(-100%)"
                };
            case "right-start":
                return {
                    top: `${Math.round(t.top - e.top + o)}px`,
                    left: `${Math.round(t.left - e.left + t.width + r)}px`,
                    transform: ""
                };
            case "right-end":
                return {
                    top: `${Math.round(t.top - e.top + t.height + o)}px`,
                    left: `${Math.round(t.left - e.left + t.width + r)}px`,
                    transform: "translateY(-100%)"
                };
            case "left-start":
                return {
                    top: `${Math.round(t.top - e.top + o)}px`,
                    left: `${Math.round(t.left - e.left + r)}px`,
                    transform: "translateX(-100%)"
                };
            case "left-end":
                return {
                    top: `${Math.round(t.top - e.top + t.height + o)}px`,
                    left: `${Math.round(t.left - e.left + r)}px`,
                    transform: "translateX(-100%) translateY(-100%)"
                };
            case "top":
                return {
                    top: `${Math.round(t.top - e.top + o)}px`,
                    left: `${Math.round(t.left - e.left + t.width / 2 + r)}px`,
                    transform: "translateY(-100%) translateX(-50%)"
                };
            case "right":
                return {
                    top: `${Math.round(t.top - e.top + t.height / 2 + o)}px`,
                    left: `${Math.round(t.left - e.left + t.width + r)}px`,
                    transform: "translateY(-50%)"
                };
            case "left":
                return {
                    top: `${Math.round(t.top - e.top + t.height / 2 + o)}px`,
                    left: `${Math.round(t.left - e.left + r)}px`,
                    transform: "translateY(-50%) translateX(-100%)"
                };
            default:
                return {
                    top: `${Math.round(t.top - e.top + t.height + o)}px`,
                    left: `${Math.round(t.left - e.left + t.width / 2 + r)}px`,
                    transform: "translateX(-50%)"
                };
        }
    }
    let le, yt, xt, $t, Z, se, $e, Mt, St, Tt, Ct;
    ({ h: le, defineComponent: yt, inject: xt, nextTick: $t, watch: Z, toRef: se, ref: $e, onMounted: Mt, onBeforeUnmount: St, withDirectives: Tt } = await F("vue"));
    Ct = B([
        B(".v-binder-follower-container", {
            position: "absolute",
            left: "0",
            right: "0",
            top: "0",
            height: "0",
            pointerEvents: "none",
            zIndex: "auto"
        }),
        B(".v-binder-follower-content", {
            position: "absolute",
            zIndex: "auto"
        }, [
            B("> *", {
                pointerEvents: "all"
            })
        ])
    ]);
    bn = yt({
        name: "Follower",
        inheritAttrs: !1,
        props: {
            show: Boolean,
            enabled: {
                type: Boolean,
                default: void 0
            },
            placement: {
                type: String,
                default: "bottom"
            },
            syncTrigger: {
                type: Array,
                default: [
                    "resize",
                    "scroll"
                ]
            },
            to: [
                String,
                Object
            ],
            flip: {
                type: Boolean,
                default: !0
            },
            internalShift: Boolean,
            x: Number,
            y: Number,
            width: String,
            minWidth: String,
            containerClass: String,
            teleportDisabled: Boolean,
            zindexable: {
                type: Boolean,
                default: !0
            },
            zIndex: Number,
            overlap: Boolean
        },
        setup (n) {
            const e = xt("VBinder"), t = N(()=>n.enabled !== void 0 ? n.enabled : n.show), o = $e(null), r = $e(null), s = ()=>{
                const { syncTrigger: d } = n;
                d.includes("scroll") && e.addScrollListener(u), d.includes("resize") && e.addResizeListener(u);
            }, b = ()=>{
                e.removeScrollListener(u), e.removeResizeListener(u);
            };
            Mt(()=>{
                t.value && (u(), s());
            });
            const w = ee();
            Ct.mount({
                id: "vueuc/binder",
                head: !0,
                anchorMetaName: te,
                ssr: w
            }), St(()=>{
                b();
            }), _e(()=>{
                t.value && u();
            });
            const u = ()=>{
                if (!t.value) return;
                const d = o.value;
                if (d === null) return;
                const f = e.targetRef, { x: m, y: v, overlap: a } = n, i = m !== void 0 && v !== void 0 ? Qe(m, v) : re(f);
                d.style.setProperty("--v-target-width", `${Math.round(i.width)}px`), d.style.setProperty("--v-target-height", `${Math.round(i.height)}px`);
                const { width: g, minWidth: M, placement: z, internalShift: Y, flip: O } = n;
                d.setAttribute("v-placement", z), a ? d.setAttribute("v-overlap", "") : d.removeAttribute("v-overlap");
                const { style: C } = d;
                g === "target" ? C.width = `${i.width}px` : g !== void 0 ? C.width = g : C.width = "", M === "target" ? C.minWidth = `${i.width}px` : M !== void 0 ? C.minWidth = M : C.minWidth = "";
                const L = re(d), D = re(r.value), { left: V, top: j, placement: _ } = bt(z, i, L, Y, O, a), l = wt(_, a), { left: c, top: y, transform: x } = gt(_, D, i, j, V, a);
                d.setAttribute("v-placement", _), d.style.setProperty("--v-offset-left", `${Math.round(V)}px`), d.style.setProperty("--v-offset-top", `${Math.round(j)}px`), d.style.transform = `translateX(${c}) translateY(${y}) ${x}`, d.style.setProperty("--v-transform-origin", l), d.style.transformOrigin = l;
            };
            Z(t, (d)=>{
                d ? (s(), h()) : b();
            });
            const h = ()=>{
                $t().then(u).catch((d)=>console.error(d));
            };
            [
                "placement",
                "x",
                "y",
                "internalShift",
                "flip",
                "width",
                "overlap",
                "minWidth"
            ].forEach((d)=>{
                Z(se(n, d), u);
            }), [
                "teleportDisabled"
            ].forEach((d)=>{
                Z(se(n, d), h);
            }), Z(se(n, "syncTrigger"), (d)=>{
                d.includes("resize") ? e.addResizeListener(u) : e.removeResizeListener(u), d.includes("scroll") ? e.addScrollListener(u) : e.removeScrollListener(u);
            });
            const p = Ne(), $ = N(()=>{
                const { to: d } = n;
                if (d !== void 0) return d;
                p.value;
            });
            return {
                VBinder: e,
                mergedEnabled: t,
                offsetContainerRef: r,
                followerRef: o,
                mergedTo: $,
                syncPosition: u
            };
        },
        render () {
            return le(ht, {
                show: this.show,
                to: this.mergedTo,
                disabled: this.teleportDisabled
            }, {
                default: ()=>{
                    var n, e;
                    const t = le("div", {
                        class: [
                            "v-binder-follower-container",
                            this.containerClass
                        ],
                        ref: "offsetContainerRef"
                    }, [
                        le("div", {
                            class: "v-binder-follower-content",
                            ref: "followerRef"
                        }, (e = (n = this.$slots).default) === null || e === void 0 ? void 0 : e.call(n))
                    ]);
                    return this.zindexable ? Tt(t, [
                        [
                            Ue,
                            {
                                enabled: this.mergedEnabled,
                                zIndex: this.zIndex
                            }
                        ]
                    ]) : t;
                }
            });
        }
    });
    class zt {
        constructor(){
            this.handleResize = this.handleResize.bind(this), this.observer = new (typeof window < "u" && window.ResizeObserver || Pe)(this.handleResize), this.elHandlersMap = new Map;
        }
        handleResize(e) {
            for (const t of e){
                const o = this.elHandlersMap.get(t.target);
                o !== void 0 && o(t);
            }
        }
        registerHandler(e, t) {
            this.elHandlersMap.set(e, t), this.observer.observe(e);
        }
        unregisterHandler(e) {
            this.elHandlersMap.has(e) && (this.elHandlersMap.delete(e), this.observer.unobserve(e));
        }
    }
    let It, Et, Ft, At, Bt;
    Me = new zt;
    ({ defineComponent: It, renderSlot: Et, getCurrentInstance: Ft, onMounted: At, onBeforeUnmount: Bt } = await F("vue"));
    Se = It({
        name: "ResizeObserver",
        props: {
            onResize: Function
        },
        setup (n) {
            let e = !1;
            const t = Ft().proxy;
            function o(r) {
                const { onResize: s } = n;
                s !== void 0 && s(r);
            }
            At(()=>{
                const r = t.$el;
                if (r === void 0) {
                    ve("resize-observer", "$el does not exist.");
                    return;
                }
                if (r.nextElementSibling !== r.nextSibling && r.nodeType === 3 && r.nodeValue !== "") {
                    ve("resize-observer", "$el can not be observed (it may be a text node).");
                    return;
                }
                r.nextElementSibling !== null && (Me.registerHandler(r.nextElementSibling, o), e = !0);
            }), Bt(()=>{
                e && Me.unregisterHandler(t.$el.nextElementSibling);
            });
        },
        render () {
            return Et(this.$slots, "default");
        }
    });
    let R;
    function Wt() {
        return typeof document > "u" ? !1 : (R === void 0 && ("matchMedia" in window ? R = window.matchMedia("(pointer:coarse)").matches : R = !1), R);
    }
    let ue;
    function Te() {
        return typeof document > "u" ? 1 : (ue === void 0 && (ue = "chrome" in window ? window.devicePixelRatio : 1), ue);
    }
    const Oe = "VVirtualListXScroll", { computed: kt, provide: Ot, ref: Ce } = await F("vue");
    function Lt({ columnsRef: n, renderColRef: e, renderItemWithColsRef: t }) {
        const o = Ce(0), r = Ce(0), s = kt(()=>{
            const h = n.value;
            if (h.length === 0) return null;
            const p = new ke(h.length, 0);
            return h.forEach(($, d)=>{
                p.add(d, $.width);
            }), p;
        }), b = N(()=>{
            const h = s.value;
            return h !== null ? Math.max(h.getBound(r.value) - 1, 0) : 0;
        }), w = (h)=>{
            const p = s.value;
            return p !== null ? p.sum(h) : 0;
        }, u = N(()=>{
            const h = s.value;
            return h !== null ? Math.min(h.getBound(r.value + o.value) + 1, n.value.length - 1) : 0;
        });
        return Ot(Oe, {
            startIndexRef: b,
            endIndexRef: u,
            columnsRef: n,
            renderColRef: e,
            renderItemWithColsRef: t,
            getLeft: w
        }), {
            listWidthRef: o,
            scrollLeftRef: r
        };
    }
    let Vt, Ht, ze, Xt, q, Yt, K, Dt, X, jt, _t, ae, Nt, Ut, Pt, qt, Kt, Gt, Jt, Ie, Qt, Ee, Zt, W, Rt;
    ({ defineComponent: Vt, inject: Ht } = await F("vue"));
    ze = Vt({
        name: "VirtualListRow",
        props: {
            index: {
                type: Number,
                required: !0
            },
            item: {
                type: Object,
                required: !0
            }
        },
        setup () {
            const { startIndexRef: n, endIndexRef: e, columnsRef: t, getLeft: o, renderColRef: r, renderItemWithColsRef: s } = Ht(Oe);
            return {
                startIndex: n,
                endIndex: e,
                columns: t,
                renderCol: r,
                renderItemWithCols: s,
                getLeft: o
            };
        },
        render () {
            const { startIndex: n, endIndex: e, columns: t, renderCol: o, renderItemWithCols: r, getLeft: s, item: b } = this;
            if (r != null) return r({
                itemIndex: this.index,
                startColIndex: n,
                endColIndex: e,
                allColumns: t,
                item: b,
                getLeft: s
            });
            if (o != null) {
                const w = [];
                for(let u = n; u <= e; ++u){
                    const h = t[u];
                    w.push(o({
                        column: h,
                        left: s(u),
                        item: b
                    }));
                }
                return w;
            }
            return null;
        }
    });
    ({ mergeProps: Xt, computed: q, defineComponent: Yt, ref: K, onMounted: Dt, h: X, onActivated: jt, onDeactivated: _t, toRef: ae } = await F("vue"));
    Nt = B(".v-vl", {
        maxHeight: "inherit",
        height: "100%",
        overflow: "auto",
        minWidth: "1px"
    }, [
        B("&:not(.v-vl--show-scrollbar)", {
            scrollbarWidth: "none"
        }, [
            B("&::-webkit-scrollbar, &::-webkit-scrollbar-track-piece, &::-webkit-scrollbar-thumb", {
                width: 0,
                height: 0,
                display: "none"
            })
        ])
    ]);
    wn = Yt({
        name: "VirtualList",
        inheritAttrs: !1,
        props: {
            showScrollbar: {
                type: Boolean,
                default: !0
            },
            columns: {
                type: Array,
                default: ()=>[]
            },
            renderCol: Function,
            renderItemWithCols: Function,
            items: {
                type: Array,
                default: ()=>[]
            },
            itemSize: {
                type: Number,
                required: !0
            },
            itemResizable: Boolean,
            itemsStyle: [
                String,
                Object
            ],
            visibleItemsTag: {
                type: [
                    String,
                    Object
                ],
                default: "div"
            },
            visibleItemsProps: Object,
            ignoreItemResize: Boolean,
            onScroll: Function,
            onWheel: Function,
            onResize: Function,
            defaultScrollKey: [
                Number,
                String
            ],
            defaultScrollIndex: Number,
            keyField: {
                type: String,
                default: "key"
            },
            paddingTop: {
                type: [
                    Number,
                    String
                ],
                default: 0
            },
            paddingBottom: {
                type: [
                    Number,
                    String
                ],
                default: 0
            }
        },
        setup (n) {
            const e = ee();
            Nt.mount({
                id: "vueuc/virtual-list",
                head: !0,
                anchorMetaName: te,
                ssr: e
            }), Dt(()=>{
                const { defaultScrollIndex: l, defaultScrollKey: c } = n;
                l != null ? a({
                    index: l
                }) : c != null && a({
                    key: c
                });
            });
            let t = !1, o = !1;
            jt(()=>{
                if (t = !1, !o) {
                    o = !0;
                    return;
                }
                a({
                    top: f.value,
                    left: b.value
                });
            }), _t(()=>{
                t = !0, o || (o = !0);
            });
            const r = N(()=>{
                if (n.renderCol == null && n.renderItemWithCols == null || n.columns.length === 0) return;
                let l = 0;
                return n.columns.forEach((c)=>{
                    l += c.width;
                }), l;
            }), s = q(()=>{
                const l = new Map, { keyField: c } = n;
                return n.items.forEach((y, x)=>{
                    l.set(y[c], x);
                }), l;
            }), { scrollLeftRef: b, listWidthRef: w } = Lt({
                columnsRef: ae(n, "columns"),
                renderColRef: ae(n, "renderCol"),
                renderItemWithColsRef: ae(n, "renderItemWithCols")
            }), u = K(null), h = K(void 0), p = new Map, $ = q(()=>{
                const { items: l, itemSize: c, keyField: y } = n, x = new ke(l.length, c);
                return l.forEach((E, S)=>{
                    const T = E[y], I = p.get(T);
                    I !== void 0 && x.add(S, I);
                }), x;
            }), d = K(0), f = K(0), m = N(()=>Math.max($.value.getBound(f.value - pe(n.paddingTop)) - 1, 0)), v = q(()=>{
                const { value: l } = h;
                if (l === void 0) return [];
                const { items: c, itemSize: y } = n, x = m.value, E = Math.min(x + Math.ceil(l / y + 1), c.length - 1), S = [];
                for(let T = x; T <= E; ++T)S.push(c[T]);
                return S;
            }), a = (l, c)=>{
                if (typeof l == "number") {
                    z(l, c, "auto");
                    return;
                }
                const { left: y, top: x, index: E, key: S, position: T, behavior: I, debounce: A = !0 } = l;
                if (y !== void 0 || x !== void 0) z(y, x, I);
                else if (E !== void 0) M(E, I, A);
                else if (S !== void 0) {
                    const ne = s.value.get(S);
                    ne !== void 0 && M(ne, I, A);
                } else T === "bottom" ? z(0, Number.MAX_SAFE_INTEGER, I) : T === "top" && z(0, 0, I);
            };
            let i, g = null;
            function M(l, c, y) {
                const x = u.value;
                if (x == null) return;
                const { value: E } = $, S = E.sum(l) + pe(n.paddingTop);
                if (!y) x.scrollTo({
                    left: 0,
                    top: S,
                    behavior: c
                });
                else {
                    i = l, g !== null && window.clearTimeout(g), g = window.setTimeout(()=>{
                        i = void 0, g = null;
                    }, 16);
                    const { scrollTop: T, offsetHeight: I } = x;
                    if (S > T) {
                        const A = E.get(l);
                        S + A <= T + I || x.scrollTo({
                            left: 0,
                            top: S + A - I,
                            behavior: c
                        });
                    } else x.scrollTo({
                        left: 0,
                        top: S,
                        behavior: c
                    });
                }
            }
            function z(l, c, y) {
                const x = u.value;
                x?.scrollTo({
                    left: l,
                    top: c,
                    behavior: y
                });
            }
            function Y(l, c) {
                var y, x, E;
                if (t || n.ignoreItemResize || _(c.target)) return;
                const { value: S } = $, T = s.value.get(l), I = S.get(T), A = (E = (x = (y = c.borderBoxSize) === null || y === void 0 ? void 0 : y[0]) === null || x === void 0 ? void 0 : x.blockSize) !== null && E !== void 0 ? E : c.contentRect.height;
                if (A === I) return;
                A - n.itemSize === 0 ? p.delete(l) : p.set(l, A - n.itemSize);
                const U = A - I;
                if (U === 0) return;
                S.add(T, U);
                const H = u.value;
                if (H != null) {
                    if (i === void 0) {
                        const oe = S.sum(T);
                        H.scrollTop > oe && H.scrollBy(0, U);
                    } else if (T < i) H.scrollBy(0, U);
                    else if (T === i) {
                        const oe = S.sum(T);
                        A + oe > H.scrollTop + H.offsetHeight && H.scrollBy(0, U);
                    }
                    j();
                }
                d.value++;
            }
            const O = !Wt();
            let C = !1;
            function L(l) {
                var c;
                (c = n.onScroll) === null || c === void 0 || c.call(n, l), (!O || !C) && j();
            }
            function D(l) {
                var c;
                if ((c = n.onWheel) === null || c === void 0 || c.call(n, l), O) {
                    const y = u.value;
                    if (y != null) {
                        if (l.deltaX === 0 && (y.scrollTop === 0 && l.deltaY <= 0 || y.scrollTop + y.offsetHeight >= y.scrollHeight && l.deltaY >= 0)) return;
                        l.preventDefault(), y.scrollTop += l.deltaY / Te(), y.scrollLeft += l.deltaX / Te(), j(), C = !0, Ae(()=>{
                            C = !1;
                        });
                    }
                }
            }
            function V(l) {
                if (t || _(l.target)) return;
                if (n.renderCol == null && n.renderItemWithCols == null) {
                    if (l.contentRect.height === h.value) return;
                } else if (l.contentRect.height === h.value && l.contentRect.width === w.value) return;
                h.value = l.contentRect.height, w.value = l.contentRect.width;
                const { onResize: c } = n;
                c !== void 0 && c(l);
            }
            function j() {
                const { value: l } = u;
                l != null && (f.value = l.scrollTop, b.value = l.scrollLeft);
            }
            function _(l) {
                let c = l;
                for(; c !== null;){
                    if (c.style.display === "none") return !0;
                    c = c.parentElement;
                }
                return !1;
            }
            return {
                listHeight: h,
                listStyle: {
                    overflow: "auto"
                },
                keyToIndex: s,
                itemsStyle: q(()=>{
                    const { itemResizable: l } = n, c = P($.value.sum());
                    return d.value, [
                        n.itemsStyle,
                        {
                            boxSizing: "content-box",
                            width: P(r.value),
                            height: l ? "" : c,
                            minHeight: l ? c : "",
                            paddingTop: P(n.paddingTop),
                            paddingBottom: P(n.paddingBottom)
                        }
                    ];
                }),
                visibleItemsStyle: q(()=>(d.value, {
                        transform: `translateY(${P($.value.sum(m.value))})`
                    })),
                viewportItems: v,
                listElRef: u,
                itemsElRef: K(null),
                scrollTo: a,
                handleListResize: V,
                handleListScroll: L,
                handleListWheel: D,
                handleItemResize: Y
            };
        },
        render () {
            const { itemResizable: n, keyField: e, keyToIndex: t, visibleItemsTag: o } = this;
            return X(Se, {
                onResize: this.handleListResize
            }, {
                default: ()=>{
                    var r, s;
                    return X("div", Xt(this.$attrs, {
                        class: [
                            "v-vl",
                            this.showScrollbar && "v-vl--show-scrollbar"
                        ],
                        onScroll: this.handleListScroll,
                        onWheel: this.handleListWheel,
                        ref: "listElRef"
                    }), [
                        this.items.length !== 0 ? X("div", {
                            ref: "itemsElRef",
                            class: "v-vl-items",
                            style: this.itemsStyle
                        }, [
                            X(o, Object.assign({
                                class: "v-vl-visible-items",
                                style: this.visibleItemsStyle
                            }, this.visibleItemsProps), {
                                default: ()=>{
                                    const { renderCol: b, renderItemWithCols: w } = this;
                                    return this.viewportItems.map((u)=>{
                                        const h = u[e], p = t.get(h), $ = b != null ? X(ze, {
                                            index: p,
                                            item: u
                                        }) : void 0, d = w != null ? X(ze, {
                                            index: p,
                                            item: u
                                        }) : void 0, f = this.$slots.default({
                                            item: u,
                                            renderedCols: $,
                                            renderedItemWithCols: d,
                                            index: p
                                        })[0];
                                        return n ? X(Se, {
                                            key: h,
                                            onResize: (m)=>this.handleItemResize(h, m)
                                        }, {
                                            default: ()=>f
                                        }) : (f.key = h, f);
                                    });
                                }
                            })
                        ]) : (s = (r = this.$slots).empty) === null || s === void 0 ? void 0 : s.call(r)
                    ]);
                }
            });
        }
    });
    ({ defineComponent: Ut, h: Pt, ref: qt } = await F("vue"));
    Kt = B(".v-x-scroll", {
        overflow: "auto",
        scrollbarWidth: "none"
    }, [
        B("&::-webkit-scrollbar", {
            width: 0,
            height: 0
        })
    ]);
    gn = Ut({
        name: "XScroll",
        props: {
            disabled: Boolean,
            onScroll: Function
        },
        setup () {
            const n = qt(null);
            function e(r) {
                !(r.currentTarget.offsetWidth < r.currentTarget.scrollWidth) || r.deltaY === 0 || (r.currentTarget.scrollLeft += r.deltaY + r.deltaX, r.preventDefault());
            }
            const t = ee();
            return Kt.mount({
                id: "vueuc/x-scroll",
                head: !0,
                anchorMetaName: te,
                ssr: t
            }), Object.assign({
                selfRef: n,
                handleWheel: e
            }, {
                scrollTo (...r) {
                    var s;
                    (s = n.value) === null || s === void 0 || s.scrollTo(...r);
                }
            });
        },
        render () {
            return Pt("div", {
                ref: "selfRef",
                onScroll: this.onScroll,
                onWheel: this.disabled ? void 0 : this.handleWheel,
                class: "v-x-scroll"
            }, this.$slots);
        }
    });
    ({ defineComponent: Gt, renderSlot: Jt, h: Ie, onMounted: Qt, ref: Ee, nextTick: Zt } = await F("vue"));
    W = "v-hidden";
    Rt = B("[v-hidden]", {
        display: "none!important"
    });
    yn = Gt({
        name: "Overflow",
        props: {
            getCounter: Function,
            getTail: Function,
            updateCounter: Function,
            onUpdateCount: Function,
            onUpdateOverflow: Function
        },
        setup (n, { slots: e }) {
            const t = Ee(null), o = Ee(null);
            function r(b) {
                const { value: w } = t, { getCounter: u, getTail: h } = n;
                let p;
                if (u !== void 0 ? p = u() : p = o.value, !w || !p) return;
                p.hasAttribute(W) && p.removeAttribute(W);
                const { children: $ } = w;
                if (b.showAllItemsBeforeCalculate) for (const M of $)M.hasAttribute(W) && M.removeAttribute(W);
                const d = w.offsetWidth, f = [], m = e.tail ? h?.() : null;
                let v = m ? m.offsetWidth : 0, a = !1;
                const i = w.children.length - (e.tail ? 1 : 0);
                for(let M = 0; M < i - 1; ++M){
                    if (M < 0) continue;
                    const z = $[M];
                    if (a) {
                        z.hasAttribute(W) || z.setAttribute(W, "");
                        continue;
                    } else z.hasAttribute(W) && z.removeAttribute(W);
                    const Y = z.offsetWidth;
                    if (v += Y, f[M] = Y, v > d) {
                        const { updateCounter: O } = n;
                        for(let C = M; C >= 0; --C){
                            const L = i - 1 - C;
                            O !== void 0 ? O(L) : p.textContent = `${L}`;
                            const D = p.offsetWidth;
                            if (v -= f[C], v + D <= d || C === 0) {
                                a = !0, M = C - 1, m && (M === -1 ? (m.style.maxWidth = `${d - D}px`, m.style.boxSizing = "border-box") : m.style.maxWidth = "");
                                const { onUpdateCount: V } = n;
                                V && V(L);
                                break;
                            }
                        }
                    }
                }
                const { onUpdateOverflow: g } = n;
                a ? g !== void 0 && g(!0) : (g !== void 0 && g(!1), p.setAttribute(W, ""));
            }
            const s = ee();
            return Rt.mount({
                id: "vueuc/overflow",
                head: !0,
                anchorMetaName: te,
                ssr: s
            }), Qt(()=>r({
                    showAllItemsBeforeCalculate: !1
                })), {
                selfRef: t,
                counterRef: o,
                sync: r
            };
        },
        render () {
            const { $slots: n } = this;
            return Zt(()=>this.sync({
                    showAllItemsBeforeCalculate: !1
                })), Ie("div", {
                class: "v-overflow",
                ref: "selfRef"
            }, [
                Jt(n, "default"),
                n.counter ? n.counter() : Ie("span", {
                    style: {
                        display: "inline-block"
                    },
                    ref: "counterRef"
                }),
                n.tail ? n.tail() : null
            ]);
        }
    });
    function Le(n) {
        return n instanceof HTMLElement;
    }
    function Ve(n) {
        for(let e = 0; e < n.childNodes.length; e++){
            const t = n.childNodes[e];
            if (Le(t) && (Xe(t) || Ve(t))) return !0;
        }
        return !1;
    }
    function He(n) {
        for(let e = n.childNodes.length - 1; e >= 0; e--){
            const t = n.childNodes[e];
            if (Le(t) && (Xe(t) || He(t))) return !0;
        }
        return !1;
    }
    function Xe(n) {
        if (!en(n)) return !1;
        try {
            n.focus({
                preventScroll: !0
            });
        } catch  {}
        return document.activeElement === n;
    }
    function en(n) {
        if (n.tabIndex > 0 || n.tabIndex === 0 && n.getAttribute("tabIndex") !== null) return !0;
        if (n.getAttribute("disabled")) return !1;
        switch(n.nodeName){
            case "A":
                return !!n.href && n.rel !== "ignore";
            case "INPUT":
                return n.type !== "hidden" && n.type !== "file";
            case "SELECT":
            case "TEXTAREA":
                return !0;
            default:
                return !1;
        }
    }
    const { h: de, defineComponent: tn, ref: Fe, Fragment: nn, onMounted: on, onBeforeUnmount: rn, watch: ln } = await F("vue");
    let G = [];
    xn = tn({
        name: "FocusTrap",
        props: {
            disabled: Boolean,
            active: Boolean,
            autoFocus: {
                type: Boolean,
                default: !0
            },
            onEsc: Function,
            initialFocusTo: [
                String,
                Function
            ],
            finalFocusTo: [
                String,
                Function
            ],
            returnFocusOnDeactivated: {
                type: Boolean,
                default: !0
            }
        },
        setup (n) {
            const e = Ye(), t = Fe(null), o = Fe(null);
            let r = !1, s = !1;
            const b = typeof document > "u" ? null : document.activeElement;
            function w() {
                return G[G.length - 1] === e;
            }
            function u(a) {
                var i;
                a.code === "Escape" && w() && ((i = n.onEsc) === null || i === void 0 || i.call(n, a));
            }
            on(()=>{
                ln(()=>n.active, (a)=>{
                    a ? ($(), fe("keydown", document, u)) : (J("keydown", document, u), r && d());
                }, {
                    immediate: !0
                });
            }), rn(()=>{
                J("keydown", document, u), r && d();
            });
            function h(a) {
                if (!s && w()) {
                    const i = p();
                    if (i === null || i.contains(De(a))) return;
                    f("first");
                }
            }
            function p() {
                const a = t.value;
                if (a === null) return null;
                let i = a;
                for(; i = i.nextSibling, !(i === null || i instanceof Element && i.tagName === "DIV"););
                return i;
            }
            function $() {
                var a;
                if (!n.disabled) {
                    if (G.push(e), n.autoFocus) {
                        const { initialFocusTo: i } = n;
                        i === void 0 ? f("first") : (a = we(i)) === null || a === void 0 || a.focus({
                            preventScroll: !0
                        });
                    }
                    r = !0, document.addEventListener("focus", h, !0);
                }
            }
            function d() {
                var a;
                if (n.disabled || (document.removeEventListener("focus", h, !0), G = G.filter((g)=>g !== e), w())) return;
                const { finalFocusTo: i } = n;
                i !== void 0 ? (a = we(i)) === null || a === void 0 || a.focus({
                    preventScroll: !0
                }) : n.returnFocusOnDeactivated && b instanceof HTMLElement && (s = !0, b.focus({
                    preventScroll: !0
                }), s = !1);
            }
            function f(a) {
                if (w() && n.active) {
                    const i = t.value, g = o.value;
                    if (i !== null && g !== null) {
                        const M = p();
                        if (M == null || M === g) {
                            s = !0, i.focus({
                                preventScroll: !0
                            }), s = !1;
                            return;
                        }
                        s = !0;
                        const z = a === "first" ? Ve(M) : He(M);
                        s = !1, z || (s = !0, i.focus({
                            preventScroll: !0
                        }), s = !1);
                    }
                }
            }
            function m(a) {
                if (s) return;
                const i = p();
                i !== null && (a.relatedTarget !== null && i.contains(a.relatedTarget) ? f("last") : f("first"));
            }
            function v(a) {
                s || (a.relatedTarget !== null && a.relatedTarget === t.value ? f("last") : f("first"));
            }
            return {
                focusableStartRef: t,
                focusableEndRef: o,
                focusableStyle: "position: absolute; height: 0; width: 0;",
                handleStartFocus: m,
                handleEndFocus: v
            };
        },
        render () {
            const { default: n } = this.$slots;
            if (n === void 0) return null;
            if (this.disabled) return n();
            const { active: e, focusableStyle: t } = this;
            return de(nn, null, [
                de("div", {
                    "aria-hidden": "true",
                    tabindex: e ? "0" : "-1",
                    ref: "focusableStartRef",
                    style: t,
                    onFocus: this.handleStartFocus
                }),
                n(),
                de("div", {
                    "aria-hidden": "true",
                    style: t,
                    ref: "focusableEndRef",
                    tabindex: e ? "0" : "-1",
                    onFocus: this.handleEndFocus
                })
            ]);
        }
    });
});
export { mn as B, xn as F, ht as L, Se as V, bn as a, vn as b, wn as c, yn as d, gn as e, Me as r, __tla };
