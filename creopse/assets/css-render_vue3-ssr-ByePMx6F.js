import { i as u } from "./federation-runtime-292sBUFb.js";
let l;
let __tla = (async ()=>{
    const { inject: i } = await u("vue"), o = "@css-render/vue3-ssr";
    function c(e, n) {
        return `<style cssr-id="${e}">
${n}
</style>`;
    }
    function d(e, n, t) {
        const { styles: r, ids: s } = t;
        s.has(e) || r !== null && (s.add(e), r.push(c(e, n)));
    }
    const a = typeof document < "u";
    l = function() {
        if (a) return;
        const e = i(o, null);
        if (e !== null) return {
            adapter: (n, t)=>d(n, t, e),
            context: e
        };
    };
})();
export { l as u, __tla };
