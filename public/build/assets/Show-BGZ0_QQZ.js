import{r as p,j as r,$ as H,K as J,L as Q,S as G}from"./app-B3GMgS3F.js";import{M as X}from"./MainLayout-C1GVL1Sj.js";/* empty css            */import"./index-DHX4EN4w.js";import"./index-PcahY3Wo.js";import"./index-ELQsM5Hn.js";const ee=e=>new Intl.NumberFormat("id-ID",{style:"currency",currency:"IDR",minimumFractionDigits:0}).format(e),A=e=>[...new Set(e.filter(t=>!!t))].sort((t,a)=>t.localeCompare(a,"id",{numeric:!0}));function R({label:e,options:t,selected:a,onSelect:l}){return t.length<2?null:r.jsxs("div",{role:"group","aria-label":e,className:"flex flex-wrap items-center gap-2",children:[r.jsx("span",{className:"w-16 text-sm font-medium text-gray-500 dark:text-zinc-400",children:e}),["",...t].map(o=>r.jsx("button",{type:"button","aria-pressed":a===o,onClick:()=>l(o),className:`rounded-full border px-4 py-2 text-sm font-semibold transition-colors ${a===o?"border-red-600 bg-red-600 text-white":"border-gray-300 bg-white text-gray-700 hover:border-red-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300"}`,children:o||"Semua"},o))]})}function te({showtime:e}){var o,n,s,i,d;const t=((o=e.studio)==null?void 0:o.capacity)??0,a=e.seats_left===0,l=e.seats_left<=t*.2;return r.jsxs("div",{className:"group flex flex-col justify-between rounded-xl border border-gray-200 bg-gray-50 p-5 transition-all hover:border-red-500 hover:shadow-md dark:border-zinc-700 dark:bg-zinc-950 dark:hover:border-red-500",children:[r.jsxs("div",{children:[r.jsxs("div",{className:"mb-3 flex items-start justify-between gap-3 border-b border-gray-200 pb-3 dark:border-zinc-800",children:[r.jsxs("div",{children:[r.jsx("p",{className:"font-bold text-gray-900 dark:text-white",children:(n=e.studio)==null?void 0:n.name}),r.jsx("p",{className:"text-xs text-gray-500 dark:text-zinc-400",children:(s=e.studio)==null?void 0:s.type})]}),r.jsx("p",{className:"text-sm font-bold whitespace-nowrap text-red-600 dark:text-red-500",children:ee(e.price)})]}),r.jsxs("div",{className:"mb-3 flex items-end justify-between",children:[r.jsx("p",{className:"text-3xl font-black tracking-tighter text-gray-900 dark:text-white",children:(i=e.start_time)==null?void 0:i.substring(0,5)}),r.jsxs("p",{className:"text-xs font-medium text-gray-500 dark:text-zinc-500",children:["s/d ",(d=e.end_time)==null?void 0:d.substring(0,5)]})]}),r.jsx("p",{className:`mb-5 text-xs font-medium ${l?"text-red-600 dark:text-red-400":"text-gray-500 dark:text-zinc-400"}`,children:a?"Semua kursi sudah dipesan":`Sisa ${e.seats_left} dari ${t} kursi`})]}),a?r.jsx("span",{className:"block w-full rounded-lg bg-gray-200 py-2.5 text-center text-sm font-bold text-gray-500 dark:bg-zinc-800 dark:text-zinc-400",children:"Habis"}):r.jsx(H,{href:`/booking/${e.id}`,className:"block w-full rounded-lg bg-red-600 py-2.5 text-center text-sm font-bold text-white transition-colors hover:bg-red-700",children:"Pilih Kursi"})]})}function re({groupedShowtimes:e}){const[t,a]=p.useState(""),[l,o]=p.useState(""),n=Object.values(e).flat().map(i=>i.studio),s=Object.entries(e).map(([i,d])=>({date:i,showtimes:d.filter(c=>{var u,x;return(!t||((u=c.studio)==null?void 0:u.type)===t)&&(!l||((x=c.studio)==null?void 0:x.name)===l)})})).filter(i=>i.showtimes.length>0);return r.jsxs(r.Fragment,{children:[r.jsxs("div",{className:"mb-8 flex flex-col gap-3 empty:hidden",children:[r.jsx(R,{label:"Tipe",options:A(n.map(i=>i==null?void 0:i.type)),selected:t,onSelect:i=>{a(i),o("")}}),r.jsx(R,{label:"Studio",options:A(n.filter(i=>!t||(i==null?void 0:i.type)===t).map(i=>i==null?void 0:i.name)),selected:l,onSelect:o})]}),r.jsx("div",{className:"flex flex-col gap-10",children:s.map(({date:i,showtimes:d})=>r.jsxs("div",{className:"rounded-2xl border border-gray-200 bg-white p-6 shadow-sm md:p-8 dark:border-zinc-800 dark:bg-zinc-900",children:[r.jsxs("h3",{className:"mb-6 inline-block rounded-lg bg-gray-100 px-4 py-2 text-lg font-bold text-gray-900 dark:bg-zinc-800 dark:text-white",children:["📅 ",new Date(i).toLocaleDateString("id-ID",{weekday:"long",year:"numeric",month:"long",day:"numeric"})]}),r.jsx("div",{className:"grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4",children:d.map(c=>r.jsx(te,{showtime:c},c.id))})]},i))})]})}let ae={data:""},se=e=>{if(typeof window=="object"){let t=(e?e.querySelector("#_goober"):window._goober)||Object.assign(document.createElement("style"),{innerHTML:" ",id:"_goober"});return t.nonce=window.__nonce__,t.parentNode||(e||document.head).appendChild(t),t.firstChild}return e||ae},ie=/(?:([\u0080-\uFFFF\w-%@]+) *:? *([^{;]+?);|([^;}{]*?) *{)|(}\s*)/g,le=/\/\*[^]*?\*\/|  +/g,P=/\n+/g,v=(e,t)=>{let a="",l="",o="";for(let n in e){let s=e[n];n[0]=="@"?n[1]=="i"?a=n+" "+s+";":l+=n[1]=="f"?v(s,n):n+"{"+v(s,n[1]=="k"?"":t)+"}":typeof s=="object"?l+=v(s,t?t.replace(/([^,])+/g,i=>n.replace(/([^,]*:\S+\([^)]*\))|([^,])+/g,d=>/&/.test(d)?d.replace(/&/g,i):i?i+" "+d:d)):n):s!=null&&(n=/^--/.test(n)?n:n.replace(/[A-Z]/g,"-$&").toLowerCase(),o+=v.p?v.p(n,s):n+":"+s+";")}return a+(t&&o?t+"{"+o+"}":o)+l},w={},U=e=>{if(typeof e=="object"){let t="";for(let a in e)t+=a+U(e[a]);return t}return e},oe=(e,t,a,l,o)=>{let n=U(e),s=w[n]||(w[n]=(d=>{let c=0,u=11;for(;c<d.length;)u=101*u+d.charCodeAt(c++)>>>0;return"go"+u})(n));if(!w[s]){let d=n!==e?e:(c=>{let u,x,m=[{}];for(;u=ie.exec(c.replace(le,""));)u[4]?m.shift():u[3]?(x=u[3].replace(P," ").trim(),m.unshift(m[0][x]=m[0][x]||{})):m[0][u[1]]=u[2].replace(P," ").trim();return m[0]})(e);w[s]=v(o?{["@keyframes "+s]:d}:d,a?"":"."+s)}let i=a&&w.g?w.g:null;return a&&(w.g=w[s]),((d,c,u,x)=>{x?c.data=c.data.replace(x,d):c.data.indexOf(d)===-1&&(c.data=u?d+c.data:c.data+d)})(w[s],t,l,i),s},ne=(e,t,a)=>e.reduce((l,o,n)=>{let s=t[n];if(s&&s.call){let i=s(a),d=i&&i.props&&i.props.className||/^go/.test(i)&&i;s=d?"."+d:i&&typeof i=="object"?i.props?"":v(i,""):i===!1?"":i}return l+o+(s??"")},"");function _(e){let t=this||{},a=e.call?e(t.p):e;return oe(a.unshift?a.raw?ne(a,[].slice.call(arguments,1),t.p):a.reduce((l,o)=>Object.assign(l,o&&o.call?o(t.p):o),{}):a,se(t.target),t.g,t.o,t.k)}let W,F,I;_.bind({g:1});let k=_.bind({k:1});function de(e,t,a,l){v.p=t,W=e,F=a,I=l}function j(e,t){let a=this||{};return function(){let l=arguments;function o(n,s){let i=Object.assign({},n),d=i.className||o.className;a.p=Object.assign({theme:F&&F()},i),a.o=/ *go\d+/.test(d),i.className=_.apply(a,l)+(d?" "+d:"");let c=e;return e[0]&&(c=i.as||e,delete i.as),I&&c[0]&&I(i),W(c,i)}return t?t(o):o}}var ce=e=>typeof e=="function",D=(e,t)=>ce(e)?e(t):e,pe=(()=>{let e=0;return()=>(++e).toString()})(),Y=(()=>{let e;return()=>{if(e===void 0&&typeof window<"u"){let t=matchMedia("(prefers-reduced-motion: reduce)");e=!t||t.matches}return e}})(),xe=20,T="default",q=(e,t)=>{let{toastLimit:a}=e.settings;switch(t.type){case 0:return{...e,toasts:[t.toast,...e.toasts].slice(0,a)};case 1:return{...e,toasts:e.toasts.map(s=>s.id===t.toast.id?{...s,...t.toast}:s)};case 2:let{toast:l}=t;return q(e,{type:e.toasts.find(s=>s.id===l.id)?1:0,toast:l});case 3:let{toastId:o}=t;return{...e,toasts:e.toasts.map(s=>s.id===o||o===void 0?{...s,dismissed:!0,visible:!1}:s)};case 4:return t.toastId===void 0?{...e,toasts:[]}:{...e,toasts:e.toasts.filter(s=>s.id!==t.toastId)};case 5:return{...e,pausedAt:t.time};case 6:let n=t.time-(e.pausedAt||0);return{...e,pausedAt:void 0,toasts:e.toasts.map(s=>({...s,pauseDuration:s.pauseDuration+n}))}}},S=[],K={toasts:[],pausedAt:void 0,settings:{toastLimit:xe}},y={},V=(e,t=T)=>{y[t]=q(y[t]||K,e),S.forEach(([a,l])=>{a===t&&l(y[t])})},Z=e=>Object.keys(y).forEach(t=>V(e,t)),ue=e=>Object.keys(y).find(t=>y[t].toasts.some(a=>a.id===e)),L=(e=T)=>t=>{V(t,e)},me={blank:4e3,error:4e3,success:2e3,loading:1/0,custom:4e3},ge=(e={},t=T)=>{let[a,l]=p.useState(y[t]||K),o=p.useRef(y[t]);p.useEffect(()=>(o.current!==y[t]&&l(y[t]),S.push([t,l]),()=>{let s=S.findIndex(([i])=>i===t);s>-1&&S.splice(s,1)}),[t]);let n=a.toasts.map(s=>{var i,d,c;return{...e,...e[s.type],...s,removeDelay:s.removeDelay||((i=e[s.type])==null?void 0:i.removeDelay)||(e==null?void 0:e.removeDelay),duration:s.duration||((d=e[s.type])==null?void 0:d.duration)||(e==null?void 0:e.duration)||me[s.type],style:{...e.style,...(c=e[s.type])==null?void 0:c.style,...s.style}}});return{...a,toasts:n}},he=(e,t="blank",a)=>({createdAt:Date.now(),visible:!0,dismissed:!1,type:t,ariaProps:{role:"status","aria-live":"polite"},message:e,pauseDuration:0,...a,id:(a==null?void 0:a.id)||pe()}),C=e=>(t,a)=>{let l=he(t,e,a);return L(l.toasterId||ue(l.id))({type:2,toast:l}),l.id},h=(e,t)=>C("blank")(e,t);h.error=C("error");h.success=C("success");h.loading=C("loading");h.custom=C("custom");h.dismiss=(e,t)=>{let a={type:3,toastId:e};t?L(t)(a):Z(a)};h.dismissAll=e=>h.dismiss(void 0,e);h.remove=(e,t)=>{let a={type:4,toastId:e};t?L(t)(a):Z(a)};h.removeAll=e=>h.remove(void 0,e);h.promise=(e,t,a)=>{let l=h.loading(t.loading,{...a,...a==null?void 0:a.loading});return typeof e=="function"&&(e=e()),e.then(o=>{let n=t.success?D(t.success,o):void 0;return n?h.success(n,{id:l,...a,...a==null?void 0:a.success}):h.dismiss(l),o}).catch(o=>{let n=t.error?D(t.error,o):void 0;n?h.error(n,{id:l,...a,...a==null?void 0:a.error}):h.dismiss(l)}),e};var fe=1e3,be=(e,t="default")=>{let{toasts:a,pausedAt:l}=ge(e,t),o=p.useRef(new Map).current,n=p.useCallback((x,m=fe)=>{if(o.has(x))return;let f=setTimeout(()=>{o.delete(x),s({type:4,toastId:x})},m);o.set(x,f)},[]);p.useEffect(()=>{if(l)return;let x=Date.now(),m=a.map(f=>{if(f.duration===1/0)return;let N=(f.duration||0)+f.pauseDuration-(x-f.createdAt);if(N<0){f.visible&&h.dismiss(f.id);return}return setTimeout(()=>h.dismiss(f.id,t),N)});return()=>{m.forEach(f=>f&&clearTimeout(f))}},[a,l,t]);let s=p.useCallback(L(t),[t]),i=p.useCallback(()=>{s({type:5,time:Date.now()})},[s]),d=p.useCallback((x,m)=>{s({type:1,toast:{id:x,height:m}})},[s]),c=p.useCallback(()=>{l&&s({type:6,time:Date.now()})},[l,s]),u=p.useCallback((x,m)=>{let{reverseOrder:f=!1,gutter:N=8,defaultPosition:g}=m||{},z=a.filter(b=>(b.position||g)===(x.position||g)&&b.height),$=z.findIndex(b=>b.id===x.id),M=z.filter((b,O)=>O<$&&b.visible).length;return z.filter(b=>b.visible).slice(...f?[M+1]:[0,M]).reduce((b,O)=>b+(O.height||0)+N,0)},[a]);return p.useEffect(()=>{a.forEach(x=>{if(x.dismissed)n(x.id,x.removeDelay);else{let m=o.get(x.id);m&&(clearTimeout(m),o.delete(x.id))}})},[a,n]),{toasts:a,handlers:{updateHeight:d,startPause:i,endPause:c,calculateOffset:u}}},ye=k`
from {
  transform: scale(0) rotate(45deg);
	opacity: 0;
}
to {
 transform: scale(1) rotate(45deg);
  opacity: 1;
}`,we=k`
from {
  transform: scale(0);
  opacity: 0;
}
to {
  transform: scale(1);
  opacity: 1;
}`,ke=k`
from {
  transform: scale(0) rotate(90deg);
	opacity: 0;
}
to {
  transform: scale(1) rotate(90deg);
	opacity: 1;
}`,ve=j("div")`
  width: 20px;
  opacity: 0;
  height: 20px;
  border-radius: 10px;
  background: ${e=>e.primary||"#ff4b4b"};
  position: relative;
  transform: rotate(45deg);

  animation: ${ye} 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275)
    forwards;
  animation-delay: 100ms;

  &:after,
  &:before {
    content: '';
    animation: ${we} 0.15s ease-out forwards;
    animation-delay: 150ms;
    position: absolute;
    border-radius: 3px;
    opacity: 0;
    background: ${e=>e.secondary||"#fff"};
    bottom: 9px;
    left: 4px;
    height: 2px;
    width: 12px;
  }

  &:before {
    animation: ${ke} 0.15s ease-out forwards;
    animation-delay: 180ms;
    transform: rotate(90deg);
  }
`,je=k`
  from {
    transform: rotate(0deg);
  }
  to {
    transform: rotate(360deg);
  }
`,Ne=j("div")`
  width: 12px;
  height: 12px;
  box-sizing: border-box;
  border: 2px solid;
  border-radius: 100%;
  border-color: ${e=>e.secondary||"#e0e0e0"};
  border-right-color: ${e=>e.primary||"#616161"};
  animation: ${je} 1s linear infinite;
`,ze=k`
from {
  transform: scale(0) rotate(45deg);
	opacity: 0;
}
to {
  transform: scale(1) rotate(45deg);
	opacity: 1;
}`,$e=k`
0% {
	height: 0;
	width: 0;
	opacity: 0;
}
40% {
  height: 0;
	width: 6px;
	opacity: 1;
}
100% {
  opacity: 1;
  height: 10px;
}`,Ce=j("div")`
  width: 20px;
  opacity: 0;
  height: 20px;
  border-radius: 10px;
  background: ${e=>e.primary||"#61d345"};
  position: relative;
  transform: rotate(45deg);

  animation: ${ze} 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275)
    forwards;
  animation-delay: 100ms;
  &:after {
    content: '';
    box-sizing: border-box;
    animation: ${$e} 0.2s ease-out forwards;
    opacity: 0;
    animation-delay: 200ms;
    position: absolute;
    border-right: 2px solid;
    border-bottom: 2px solid;
    border-color: ${e=>e.secondary||"#fff"};
    bottom: 6px;
    left: 6px;
    height: 10px;
    width: 6px;
  }
`,Ee=j("div")`
  position: absolute;
`,Se=j("div")`
  position: relative;
  display: flex;
  justify-content: center;
  align-items: center;
  min-width: 20px;
  min-height: 20px;
`,De=k`
from {
  transform: scale(0.6);
  opacity: 0.4;
}
to {
  transform: scale(1);
  opacity: 1;
}`,_e=j("div")`
  position: relative;
  transform: scale(0.6);
  opacity: 0.4;
  min-width: 20px;
  animation: ${De} 0.3s 0.12s cubic-bezier(0.175, 0.885, 0.32, 1.275)
    forwards;
`,Le=({toast:e})=>{let{icon:t,type:a,iconTheme:l}=e;return t!==void 0?typeof t=="string"?p.createElement(_e,null,t):t:a==="blank"?null:p.createElement(Se,null,p.createElement(Ne,{...l}),a!=="loading"&&p.createElement(Ee,null,a==="error"?p.createElement(ve,{...l}):p.createElement(Ce,{...l})))},Oe=e=>`
0% {transform: translate3d(0,${e*-200}%,0) scale(.6); opacity:.5;}
100% {transform: translate3d(0,0,0) scale(1); opacity:1;}
`,Fe=e=>`
0% {transform: translate3d(0,0,-1px) scale(1); opacity:1;}
100% {transform: translate3d(0,${e*-150}%,-1px) scale(.6); opacity:0;}
`,Ie="0%{opacity:0;} 100%{opacity:1;}",Te="0%{opacity:1;} 100%{opacity:0;}",Me=j("div")`
  display: flex;
  align-items: center;
  background: #fff;
  color: #363636;
  line-height: 1.3;
  will-change: transform;
  box-shadow: 0 3px 10px rgba(0, 0, 0, 0.1), 0 3px 3px rgba(0, 0, 0, 0.05);
  max-width: 350px;
  pointer-events: auto;
  padding: 8px 10px;
  border-radius: 8px;
`,Ae=j("div")`
  display: flex;
  justify-content: center;
  margin: 4px 10px;
  color: inherit;
  flex: 1 1 auto;
  white-space: pre-line;
`,Re=(e,t)=>{let a=e.includes("top")?1:-1,[l,o]=Y()?[Ie,Te]:[Oe(a),Fe(a)];return{animation:t?`${k(l)} 0.35s cubic-bezier(.21,1.02,.73,1) forwards`:`${k(o)} 0.4s forwards cubic-bezier(.06,.71,.55,1)`}},Pe=p.memo(({toast:e,position:t,style:a,children:l})=>{let o=e.height?Re(e.position||t||"top-center",e.visible):{opacity:0},n=p.createElement(Le,{toast:e}),s=p.createElement(Ae,{...e.ariaProps},D(e.message,e));return p.createElement(Me,{className:e.className,style:{...o,...a,...e.style}},typeof l=="function"?l({icon:n,message:s}):p.createElement(p.Fragment,null,n,s))});de(p.createElement);var Be=({id:e,className:t,style:a,onHeightUpdate:l,children:o})=>{let n=p.useCallback(s=>{if(s){let i=()=>{let d=s.getBoundingClientRect().height;l(e,d)};i(),new MutationObserver(i).observe(s,{subtree:!0,childList:!0,characterData:!0})}},[e,l]);return p.createElement("div",{ref:n,className:t,style:a},o)},He=(e,t)=>{let a=e.includes("top"),l=a?{top:0}:{bottom:0},o=e.includes("center")?{justifyContent:"center"}:e.includes("right")?{justifyContent:"flex-end"}:{};return{left:0,right:0,display:"flex",position:"absolute",transition:Y()?void 0:"all 230ms cubic-bezier(.21,1.02,.73,1)",transform:`translateY(${t*(a?1:-1)}px)`,...l,...o}},Ue=_`
  z-index: 9999;
  > * {
    pointer-events: auto;
  }
`,E=16,We=({reverseOrder:e,position:t="top-center",toastOptions:a,gutter:l,children:o,toasterId:n,containerStyle:s,containerClassName:i})=>{let{toasts:d,handlers:c}=be(a,n);return p.createElement("div",{"data-rht-toaster":n||"",style:{position:"fixed",zIndex:9999,top:E,left:E,right:E,bottom:E,pointerEvents:"none",...s},className:i,onMouseEnter:c.startPause,onMouseLeave:c.endPause},d.map(u=>{let x=u.position||t,m=c.calculateOffset(u,{reverseOrder:e,gutter:l,defaultPosition:t}),f=He(x,m);return p.createElement(Be,{id:u.id,key:u.id,onHeightUpdate:c.updateHeight,className:u.visible?Ue:"",style:f},u.type==="custom"?D(u.message,u):o?o(u):p.createElement(Pe,{toast:u,position:x}))}))},B=h;function Qe({movie:e,groupedShowtimes:t,relatedPosts:a=[]}){var N;const{auth:l,flash:o,appUrl:n}=J().props,i=(g=>{if(!g)return null;const z=/^.*(youtu.be\/|v\/|u\/\w\/|embed\/|watch\?v=|&v=)([^#&?]*).*/,$=g.match(z);return $&&$[2].length===11?`https://www.youtube.com/embed/${$[2]}?autoplay=0&rel=0`:null})(e==null?void 0:e.trailer_url);p.useEffect(()=>{o!=null&&o.message&&B.success(o.message,{style:{borderRadius:"10px",background:"#27272a",color:"#fff"}})},[o==null?void 0:o.message]);const d=typeof window<"u"?window.location.href:"",c=`Eh, nonton film "${e.title}" yuk di Cinaptic!`,u=()=>{navigator.clipboard.writeText(d),B.success("Link berhasil disalin ke clipboard! 📋",{style:{borderRadius:"10px",background:"#27272a",color:"#fff"}})},x=()=>window.open(`https://wa.me/?text=${encodeURIComponent(c+" "+d)}`,"_blank"),m=()=>window.open(`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(d)}`,"_blank"),f=()=>{e!=null&&e.id&&G.post(route("movies.favorite.toggle",e.id),{},{preserveScroll:!0})};return e?r.jsxs(X,{children:[r.jsx(We,{position:"bottom-right"}),r.jsxs(Q,{children:[r.jsx("meta",{name:"description",content:e.description||void 0,"head-key":"description"}),r.jsx("meta",{property:"og:title",content:`${e.title} | Cinaptic`,"head-key":"og:title"}),r.jsx("meta",{property:"og:description",content:e.description||"","head-key":"og:description"}),r.jsx("meta",{property:"og:image",content:`${n}/storage/${e.poster}`,"head-key":"og:image"}),r.jsx("meta",{property:"og:url",content:d,"head-key":"og:url"}),r.jsx("meta",{property:"og:type",content:"video.movie","head-key":"og:type"}),r.jsx("meta",{name:"twitter:card",content:"summary_large_image","head-key":"twitter:card"}),r.jsx("meta",{name:"twitter:title",content:`${e.title} | Cinaptic`,"head-key":"twitter:title"}),r.jsx("meta",{name:"twitter:description",content:e.description||"","head-key":"twitter:description"}),r.jsx("meta",{name:"twitter:image",content:`${n}/storage/${e.poster}`,"head-key":"twitter:image"})]}),r.jsxs("section",{className:"relative w-full overflow-hidden bg-black pt-8 pb-12 md:pt-16 lg:pb-20",children:[r.jsxs("div",{className:"absolute inset-0 z-0",children:[r.jsx("img",{src:`/storage/${e.poster}`,alt:e.title,className:"h-full w-full object-cover opacity-20 blur-md dark:opacity-30"}),r.jsx("div",{className:"absolute inset-0 bg-gradient-to-t from-gray-50 via-gray-50/80 to-transparent dark:from-zinc-950 dark:via-zinc-950/80"})]}),r.jsx("div",{className:"relative z-10 mx-auto max-w-7xl px-4 lg:px-8",children:r.jsxs("div",{className:"grid grid-cols-1 items-start gap-8 md:grid-cols-[280px,1fr] lg:gap-12",children:[r.jsx("div",{className:"mx-auto w-[200px] md:w-full",children:r.jsx("img",{src:`/storage/${e.poster}`,alt:e.title,className:"aspect-[2/3] w-full rounded-xl object-cover shadow-2xl ring-1 ring-gray-200 dark:ring-zinc-800"})}),r.jsxs("div",{className:"flex flex-col justify-center pt-4",children:[r.jsxs("div",{className:"mb-8 flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between",children:[r.jsx("h1",{className:"max-w-2xl text-4xl font-black tracking-tight text-gray-900 md:text-5xl lg:text-6xl dark:text-white",children:e.title}),r.jsxs("div",{className:"flex flex-wrap items-center gap-3",children:[!!(l!=null&&l.user)&&r.jsxs("button",{onClick:f,className:`group flex items-center gap-2 rounded-full border px-6 py-2.5 text-sm font-bold transition-all hover:scale-105 active:scale-95 ${e.is_favorited?"border-red-600 bg-red-600 text-white shadow-lg shadow-red-600/40":"border-gray-200 bg-white text-gray-700 hover:border-red-500 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300"}`,children:[r.jsx("svg",{xmlns:"http://www.w3.org/2000/svg",className:`h-5 w-5 transition-colors ${e.is_favorited?"fill-white":"group-hover:text-red-500"}`,fill:e.is_favorited?"currentColor":"none",viewBox:"0 0 24 24",stroke:"currentColor",children:r.jsx("path",{strokeLinecap:"round",strokeLinejoin:"round",strokeWidth:2.5,d:"M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"})}),r.jsx("span",{children:e.is_favorited?"Favorited":"Favorite"})]}),r.jsx("div",{className:"hidden h-8 w-px bg-gray-200 sm:block dark:bg-zinc-800"}),r.jsxs("div",{className:"flex items-center gap-2",children:[r.jsx("button",{onClick:x,title:"Share to WhatsApp",className:"flex h-10 w-10 items-center justify-center rounded-full bg-[#25D366] text-white shadow-md transition-all hover:-translate-y-1 hover:brightness-110 active:scale-90",children:r.jsx("svg",{className:"h-5 w-5 fill-current",viewBox:"0 0 24 24",children:r.jsx("path",{d:"M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.319 1.592 5.548 0 10.061-4.512 10.063-10.062.001-2.69-1.048-5.219-2.953-7.124s-4.435-2.956-7.125-2.957c-5.548 0-10.061 4.512-10.063 10.062 0 2.115.603 3.656 1.605 5.312l-1.011 3.693 3.785-.992zm11.332-6.505c-.247-.124-1.465-.722-1.692-.804-.226-.083-.391-.124-.555.124s-.638.805-.781.969c-.144.165-.289.185-.536.062-.247-.124-1.042-.383-1.986-1.226-.733-.655-1.229-1.464-1.373-1.711-.144-.247-.015-.38.109-.504.111-.112.247-.289.371-.434.124-.144.165-.247.247-.412.082-.165.042-.31-.021-.434s-.555-1.339-.761-1.835c-.2-.486-.403-.42-.555-.427h-.474c-.165 0-.433.062-.659.31-.227.247-.865.845-.865 2.062 0 1.216.886 2.392 1.01 2.557.124.165 1.744 2.663 4.223 3.732.59.255 1.05.407 1.408.521.593.188 1.132.161 1.558.098.476-.07 1.465-.598 1.671-1.176.206-.578.206-1.073.144-1.176-.062-.103-.227-.165-.474-.289z"})})}),r.jsx("button",{onClick:m,title:"Share to Facebook",className:"flex h-10 w-10 items-center justify-center rounded-full bg-[#1877F2] text-white shadow-md transition-all hover:-translate-y-1 hover:brightness-110 active:scale-90",children:r.jsx("svg",{className:"h-5 w-5 fill-current",viewBox:"0 0 24 24",children:r.jsx("path",{d:"M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"})})}),r.jsx("button",{onClick:u,title:"Copy Link",className:"flex h-10 w-10 items-center justify-center rounded-full bg-white text-zinc-700 shadow-md ring-1 ring-gray-200 transition-all hover:-translate-y-1 hover:bg-gray-50 active:scale-90 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300 dark:ring-zinc-700",children:r.jsx("svg",{xmlns:"http://www.w3.org/2000/svg",className:"h-5 w-5",fill:"none",viewBox:"0 0 24 24",stroke:"currentColor",children:r.jsx("path",{strokeLinecap:"round",strokeLinejoin:"round",strokeWidth:2,d:"M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"})})})]})]})]}),r.jsxs("div",{className:"mb-8 flex flex-wrap items-center gap-3",children:[r.jsx("span",{className:"rounded-md border border-red-600 px-2 py-0.5 text-xs font-black text-red-600 uppercase dark:border-red-500 dark:text-red-500",children:e.age||"SU"}),r.jsx("span",{className:"text-gray-300 dark:text-zinc-600",children:"|"}),r.jsxs("span",{className:"font-semibold text-gray-700 dark:text-zinc-300",children:[e.duration," Minutes"]}),r.jsx("span",{className:"text-gray-300 dark:text-zinc-600",children:"|"}),(N=e.categories)==null?void 0:N.map(g=>r.jsx("span",{className:"rounded bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-700 dark:bg-zinc-800 dark:text-zinc-300",children:g.name},g.id))]}),r.jsxs("div",{className:"mb-8 grid grid-cols-2 gap-x-8 gap-y-6 rounded-2xl border border-gray-100 bg-white/50 p-6 backdrop-blur-sm dark:border-zinc-800 dark:bg-zinc-900/40",children:[r.jsxs("div",{className:"space-y-1",children:[r.jsx("h4",{className:"text-[10px] font-black tracking-[0.2em] text-gray-400 uppercase dark:text-zinc-500",children:"Director"}),r.jsx("p",{className:"text-sm font-bold text-gray-900 dark:text-white",children:e.director||"—"})]}),r.jsxs("div",{className:"space-y-1",children:[r.jsx("h4",{className:"text-[10px] font-black tracking-[0.2em] text-gray-400 uppercase dark:text-zinc-500",children:"Writer"}),r.jsx("p",{className:"text-sm font-bold text-gray-900 dark:text-white",children:e.writer||"—"})]}),r.jsxs("div",{className:"space-y-1",children:[r.jsx("h4",{className:"text-[10px] font-black tracking-[0.2em] text-gray-400 uppercase dark:text-zinc-500",children:"Producer"}),r.jsx("p",{className:"text-sm font-bold text-gray-900 dark:text-white",children:e.producer||"—"})]}),r.jsxs("div",{className:"space-y-1",children:[r.jsx("h4",{className:"text-[10px] font-black tracking-[0.2em] text-gray-400 uppercase dark:text-zinc-500",children:"Production"}),r.jsx("p",{className:"text-sm font-bold text-gray-900 dark:text-white",children:e.production_company||"—"})]}),r.jsxs("div",{className:"col-span-2 space-y-1 border-t border-gray-100 pt-4 dark:border-zinc-800",children:[r.jsx("h4",{className:"text-[10px] font-black tracking-[0.2em] text-gray-400 uppercase dark:text-zinc-500",children:"Cast"}),r.jsx("p",{className:"text-sm leading-relaxed font-bold text-gray-900 dark:text-white",children:e.cast||"—"})]})]}),r.jsxs("div",{className:"mb-8 rounded-xl border border-gray-200 bg-white/50 p-6 backdrop-blur-sm dark:border-zinc-800 dark:bg-zinc-900/50",children:[r.jsx("h3",{className:"mb-3 text-lg font-bold text-gray-900 dark:text-white",children:"Synopsis"}),r.jsx("p",{className:"text-sm leading-relaxed text-gray-700 md:text-base dark:text-zinc-300",children:e.description})]}),i&&r.jsx("div",{className:"overflow-hidden rounded-xl border border-gray-200 bg-black shadow-lg dark:border-zinc-800",children:r.jsx("div",{className:"aspect-video w-full",children:r.jsx("iframe",{src:i,title:`${e.title} Trailer`,className:"h-full w-full border-0",allow:"accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture",allowFullScreen:!0})})})]})]})})]}),r.jsxs("section",{className:"mx-auto max-w-7xl px-4 py-12 lg:px-8",children:[r.jsxs("div",{className:"mb-10 flex items-center gap-4",children:[r.jsx("div",{className:"h-8 w-1.5 rounded-full bg-red-600"}),r.jsx("h2",{className:"text-2xl font-bold tracking-tight text-gray-900 md:text-3xl dark:text-white",children:"Pilih Jadwal & Studio"})]}),t&&Object.keys(t).length>0?r.jsx(re,{groupedShowtimes:t}):r.jsxs("div",{className:"flex flex-col items-center justify-center rounded-2xl border border-dashed border-gray-300 bg-gray-50 py-24 dark:border-zinc-800 dark:bg-zinc-900/50",children:[r.jsx("span",{className:"mb-4 text-4xl",children:"🎬"}),r.jsx("p",{className:"text-lg font-medium text-gray-500 dark:text-zinc-400",children:"Belum ada jadwal tayang untuk film ini."})]})]}),a&&a.length>0&&r.jsxs("section",{className:"mx-auto max-w-7xl border-t border-gray-200 px-4 py-12 lg:px-8 dark:border-zinc-800",children:[r.jsxs("div",{className:"mb-8 flex items-center gap-4",children:[r.jsx("div",{className:"h-8 w-1.5 rounded-full bg-red-600"}),r.jsx("h2",{className:"text-2xl font-bold tracking-tight text-gray-900 md:text-3xl dark:text-white",children:"Berita & Promo Terkait"})]}),r.jsx("div",{className:"grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4",children:a.map(g=>r.jsxs(H,{href:route("posts.show",g.slug),className:"group flex flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white transition-all hover:-translate-y-1 hover:shadow-xl hover:shadow-red-500/5 dark:border-zinc-800 dark:bg-zinc-900/80",children:[r.jsxs("div",{className:"relative aspect-video w-full overflow-hidden bg-gray-100 dark:bg-zinc-800",children:[r.jsx("img",{src:g.thumbnail?`/storage/${g.thumbnail}`:"https://images.unsplash.com/photo-1489599849927-2ee91cede3ba?q=80&w=800&auto=format&fit=crop",alt:g.title,className:"h-full w-full object-cover transition-transform duration-700 group-hover:scale-110"}),r.jsx("div",{className:"absolute inset-0 bg-gradient-to-t from-black/60 to-transparent opacity-0 transition-opacity duration-300 group-hover:opacity-100"}),r.jsx("div",{className:"absolute top-3 left-3 rounded-md bg-red-600 px-2.5 py-1 text-[10px] font-black tracking-widest text-white uppercase shadow-lg",children:g.type})]}),r.jsxs("div",{className:"flex flex-1 flex-col p-5",children:[r.jsx("h3",{className:"line-clamp-2 text-base font-bold text-gray-900 transition-colors group-hover:text-red-600 dark:text-white dark:group-hover:text-red-500",children:g.title}),r.jsx("p",{className:"mt-2 line-clamp-2 text-sm text-gray-600 dark:text-zinc-400",children:g.excerpt}),r.jsxs("div",{className:"mt-auto flex items-center justify-between pt-5 text-xs font-semibold text-gray-500 dark:text-zinc-500",children:[r.jsx("span",{children:new Date(g.published_at).toLocaleDateString("id-ID",{day:"numeric",month:"short",year:"numeric"})}),r.jsxs("span",{className:"flex items-center gap-1",children:[r.jsx("svg",{xmlns:"http://www.w3.org/2000/svg",className:"h-3.5 w-3.5 text-red-500 opacity-80",fill:"none",viewBox:"0 0 24 24",stroke:"currentColor",children:r.jsx("path",{strokeLinecap:"round",strokeLinejoin:"round",strokeWidth:2.5,d:"M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"})}),g.read_time," min"]})]})]})]},g.id))})]})]}):r.jsx("div",{className:"min-h-screen bg-black"})}export{Qe as default};
