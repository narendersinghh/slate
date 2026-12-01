/* Slate code editor: highlighted HTML (with CSS in <style>, JS in <script>, {{tags}}), line numbers, wrap, find & replace,
   format, font size, full screen. Vanilla, no build step. Usage: SlateCode.attach(textarea). The textarea stays the form field. */
(function(){'use strict';
const esc=s=>s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
const store={get(k,d){try{const v=localStorage.getItem('slate_code_'+k);return v===null?d:v}catch(e){return d}},set(k,v){try{localStorage.setItem('slate_code_'+k,v)}catch(e){}}};
// ------------------------------------------------------------------ tokenizers: push [class, text]
function css(src,T){const re=/(\/\*[\s\S]*?(?:\*\/|$))|("(?:\\.|[^"\\\n])*"?|'(?:\\.|[^'\\\n])*'?)|(@[\w-]+)|([{};:(),>+~])|(\s+)|(#[0-9a-fA-F]{3,8}\b)|(-?(?:\d*\.)?\d+[a-z%]*)|([^\s{};:(),>+~"'\/@]+|\/|@)/g;let m,depth=0,val=false,prev='';
while((m=re.exec(src))){const t=m[0];
if(m[1]){T.push(['c',t]);continue}if(m[2]){T.push(['s',t]);continue}if(m[3]){T.push(['k',t]);continue}if(m[5]){T.push(['',t]);continue}
if(m[4]){if(t==='{'){depth++;val=false}else if(t==='}'){depth=Math.max(0,depth-1);val=false}else if(t===';')val=false;else if(t===':'&&prev==='prop')val=true;T.push(['p',t]);if(t!==':')prev='';continue}
if(val){T.push([m[6]?'h':m[7]?'n':'v',t]);continue}
if(depth>0&&!/^[^;{}]*\{/.test(src.slice(re.lastIndex))&&/^\s*:/.test(src.slice(re.lastIndex))){T.push(['prop',t]);prev='prop';continue}
T.push(['sel',t])}}
const KW=/^(?:const|let|var|function|return|if|else|for|while|do|new|this|class|extends|import|export|from|try|catch|finally|throw|async|await|typeof|instanceof|in|of|null|true|false|undefined|switch|case|break|continue|default)$/;
function js(src,T){const re=/(\/\/[^\n]*|\/\*[\s\S]*?(?:\*\/|$))|("(?:\\.|[^"\\\n])*"?|'(?:\\.|[^'\\\n])*'?|`(?:\\.|[^`\\])*`?)|(\b\d+(?:\.\d+)?\b)|([A-Za-z_$][\w$]*)|(\s+|[^\sA-Za-z_$\d"'`\/]+|\/)/g;let m;
while((m=re.exec(src))){T.push([m[1]?'c':m[2]?'s':m[3]?'n':m[4]&&KW.test(m[4])?'k':'',m[0]])}}
function attrs(src,T){const re=/(\s+)|("[^"]*"?|'[^']*'?)|(=)|([^\s="']+)/g;let m,eq=false;
while((m=re.exec(src))){if(m[1])T.push(['',m[0]]);else if(m[2]){T.push(['s',m[0]]);eq=false}else if(m[3]){T.push(['p','=']);eq=true}else{T.push([eq?'s':'an',m[0]]);eq=false}}}
function html(src){const T=[];const re=/(<!--[\s\S]*?(?:-->|$))|(<!doctype[^>]*>?)|(<\/?)([a-zA-Z][\w:.-]*)((?:\s+[^\s=>\/]+(?:\s*=\s*(?:"[^"]*"?|'[^']*'?|[^\s>]+))?)*\s*)(\/?>)?|(\{\{\{?[\s\S]*?(?:\}\}\}?|$))|(&#?\w+;)|([^<{&]+|[<{&])/gi;let m;
while((m=re.exec(src))){
if(m[1]){T.push(['c',m[0]]);continue}if(m[2]){T.push(['d',m[0]]);continue}
if(m[3]){T.push(['p',m[3]]);T.push(['t',m[4]]);if(m[5])attrs(m[5],T);if(m[6])T.push(['p',m[6]]);
const n=m[4].toLowerCase();if(m[3]==='<'&&m[6]==='>'&&/^(style|script|textarea|title|pre)$/.test(n)){const end=src.toLowerCase().indexOf('</'+n,re.lastIndex),stop=end<0?src.length:end,raw=src.slice(re.lastIndex,stop);
if(n==='style')css(raw,T);else if(n==='script')js(raw,T);else T.push(['',raw]);re.lastIndex=stop}continue}
if(m[7]){T.push(['tag',m[0]]);continue}if(m[8]){T.push(['e',m[0]]);continue}T.push(['',m[0]])}
return T}
// tokens > one html string per line (spans never cross a line break)
function lines(T){const L=[];let cur='';for(const[c,t]of T){const parts=t.split('\n');parts.forEach((p,i)=>{if(i){L.push(cur);cur=''}if(p)cur+=c?'<span class="ce-'+c+'">'+esc(p)+'</span>':esc(p)})}L.push(cur);return L}
// ------------------------------------------------------------------ formatter (user action)
const BLOCK=/^(html|head|body|header|footer|main|nav|section|article|aside|div|form|fieldset|table|thead|tbody|tfoot|tr|td|th|ul|ol|li|dl|dt|dd|figure|figcaption|blockquote|h[1-6]|p|style|script|link|meta|title|noscript|template|picture|video|iframe|svg|select|option|details|summary|hr|base)$/i;
const VOID=/^(area|base|br|col|embed|hr|img|input|link|meta|source|track|wbr)$/i;
function formatCss(src,pad){let out='',lvl=0,q='',par=0,line='';const nl=()=>{const t=line.trim();if(t)out+=pad+'  '.repeat(lvl)+t+'\n';line=''};
for(let i=0;i<src.length;i++){const c=src[i];
if(q){line+=c;if(c==='\\'){line+=src[++i]||''}else if(c===q)q='';continue}
if(c==='/'&&src[i+1]==='*'){const e=src.indexOf('*/',i+2),j=e<0?src.length:e+2;nl();line=src.slice(i,j);nl();i=j-1;continue}
if(c==='"'||c==="'"){q=c;line+=c;continue}if(c==='(')par++;if(c===')')par=Math.max(0,par-1);
if(par){line+=c;continue}
if(c==='{'){line=line.trim()+' {';nl();lvl++;continue}if(c===';'){line+=';';nl();continue}if(c==='}'){nl();lvl=Math.max(0,lvl-1);line='}';nl();continue}
if(/\s/.test(c)){if(line&&!/\s$/.test(line))line+=' ';continue}
if(c===':'&&lvl>0&&!/:/.test(line)){line=line.trimEnd()+': ';while(/\s/.test(src[i+1]||''))i++;continue}line+=c}nl();return out.replace(/\n$/,'')}
function formatHtml(src){const out=[];let lvl=0,cur='';const pad=()=>'  '.repeat(lvl);const nl=()=>{const t=cur.replace(/\s+/g,' ').trim();if(t)out.push(pad()+t);cur=''};
const re=/(<!--[\s\S]*?-->)|(<!doctype[^>]*>)|(<(\/?)([a-zA-Z][\w:.-]*)(?:\s+[^\s=>\/]+(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+))?)*\s*(\/?)>)|([^<]+|<)/gi;let m;
while((m=re.exec(src))){
if(m[1]||m[2]){nl();out.push(pad()+m[0].trim());continue}
if(m[3]){const n=m[5].toLowerCase(),close=m[4]==='/',self=m[6]==='/'||VOID.test(n);
if(!BLOCK.test(n)){cur+=m[0];continue}
nl();if(close){lvl=Math.max(0,lvl-1);out.push(pad()+m[0]);continue}
if(!self&&!/^(style|script|pre|textarea|title|html|head|body)$/.test(n)){const end=src.toLowerCase().indexOf('</'+n,re.lastIndex);if(end>-1){const inner=src.slice(re.lastIndex,end);
if(inner.length<=240&&!/<\/?([a-zA-Z][\w:.-]*)/g.test(inner.replace(/<\/?(a|abbr|b|bdi|bdo|br|cite|code|data|dfn|em|i|img|kbd|mark|q|s|samp|small|span|strong|sub|sup|time|u|var|wbr|button|label|input|svg|path|use|circle|rect|g|picture|source)\b[^>]*>/gi,''))){
const ce=src.indexOf('>',end);if(ce>-1){out.push(pad()+m[0]+inner.replace(/\s+/g,' ').trim()+src.slice(end,ce+1));re.lastIndex=ce+1;continue}}}}
out.push(pad()+m[0]);if(self)continue;
if(/^(style|script|pre|textarea|title)$/.test(n)){const end=src.toLowerCase().indexOf('</'+n,re.lastIndex),stop=end<0?src.length:end,raw=src.slice(re.lastIndex,stop);re.lastIndex=stop;
if(n==='style'){const f=formatCss(raw,pad()+'  ');if(f)out.push(f)}else if(n==='title'){out[out.length-1]+=raw.trim()}else if(raw.trim()){out.push(n==='script'?raw.replace(/^\n+|\s+$/g,''):raw)}
if(n==='title'){const c=re.exec(src);if(c)out[out.length-1]+=c[0]}else{const c=re.exec(src);if(c)out.push(pad()+c[0])}continue}
lvl++;continue}
cur+=m[0]}nl();return out.join('\n')+'\n'}
// ------------------------------------------------------------------ editor
function attach(ta,opt){if(!ta||ta.__ce)return ta&&ta.__ce;opt=opt||{};
const root=document.createElement('div');root.className='ce';
root.innerHTML='<div class="ce-bar"><button type="button" class="ce-btn" data-ce="wrap" aria-pressed="false" title="Wrap long lines (Alt+Z)">Wrap lines</button><button type="button" class="ce-btn" data-ce="format" title="Indent the code: one element per line, CSS one rule per line">Format</button><button type="button" class="ce-btn" data-ce="find" title="Find and replace (Ctrl/⌘+F)">Find</button><span class="ce-sep"></span><button type="button" class="ce-btn ce-ic" data-ce="smaller" title="Smaller text" aria-label="Smaller text">A−</button><button type="button" class="ce-btn ce-ic" data-ce="bigger" title="Bigger text" aria-label="Bigger text">A+</button><button type="button" class="ce-btn" data-ce="full" title="Full screen (Esc to leave)">Full screen</button><span class="ce-pos" aria-live="off"></span></div>'
+'<div class="ce-find" hidden><input class="ce-q" type="search" placeholder="Find" aria-label="Find" spellcheck="false"><span class="ce-count"></span><button type="button" class="ce-btn ce-ic" data-ce="prev" title="Previous (Shift+Enter)" aria-label="Previous">↑</button><button type="button" class="ce-btn ce-ic" data-ce="next" title="Next (Enter)" aria-label="Next">↓</button><input class="ce-r" type="text" placeholder="Replace with" aria-label="Replace with" spellcheck="false"><button type="button" class="ce-btn" data-ce="replace">Replace</button><button type="button" class="ce-btn" data-ce="all">All</button><button type="button" class="ce-btn ce-ic" data-ce="close" title="Close (Esc)" aria-label="Close find">×</button></div>'
+'<div class="ce-body"><div class="ce-gutter" aria-hidden="true"><div class="ce-gi"></div></div><div class="ce-area"><div class="ce-layer" aria-hidden="true"><div class="ce-li"></div></div></div></div>';
ta.parentNode.insertBefore(root,ta);root.querySelector('.ce-area').appendChild(ta);ta.classList.add('ce-input');ta.setAttribute('wrap','off');ta.spellcheck=false;
const q=s=>root.querySelector(s),gi=q('.ce-gi'),li=q('.ce-li'),body=q('.ce-body'),pos=q('.ce-pos'),fb=q('.ce-find'),fq=q('.ce-q'),fr=q('.ce-r'),fc=q('.ce-count');
let wrap=store.get('wrap','1')==='1',fs=+store.get('fs','13')||13,raf=0,curLine=-1,lineCount=0;
const setWrap=v=>{wrap=v;root.classList.toggle('ce-wrap',v);q('[data-ce=wrap]').setAttribute('aria-pressed',v);ta.setAttribute('wrap',v?'soft':'off');store.set('wrap',v?'1':'0');render()};
const setFs=v=>{fs=Math.min(22,Math.max(10,v));root.style.setProperty('--ce-fs',fs+'px');store.set('fs',fs);render()};
function render(){cancelAnimationFrame(raf);raf=requestAnimationFrame(()=>{
const L=lines(html(ta.value));lineCount=L.length;li.innerHTML=L.map(l=>'<div class="ce-ln">'+l+'</div>').join('');
li.style.width=wrap?ta.clientWidth+'px':'';li.style.minWidth=wrap?'':ta.clientWidth+'px';
let g='';for(let i=1;i<=L.length;i++)g+='<div>'+i+'</div>';gi.innerHTML=g;root.style.setProperty('--ce-gw',String(L.length).length+'ch');
if(wrap){const rows=li.children,h=[];for(let i=0;i<rows.length;i++)h.push(rows[i].offsetHeight);const gr=gi.children;for(let i=0;i<gr.length;i++)gr[i].style.height=h[i]+'px'}
curLine=-1;caret();scroll()})}
function scroll(){li.style.transform='translate('+(-ta.scrollLeft)+'px,'+(-ta.scrollTop)+'px)';gi.style.transform='translateY('+(-ta.scrollTop)+'px)'}
function caret(){const s=ta.selectionStart,before=ta.value.slice(0,s),ln=before.split('\n').length-1,col=s-before.lastIndexOf('\n');pos.textContent='Ln '+(ln+1)+', Col '+col+(ta.selectionEnd>s?' ('+(ta.selectionEnd-s)+' selected)':'');
if(ln!==curLine){[gi,li].forEach(p=>{const o=p.querySelector('.ce-cur');if(o)o.classList.remove('ce-cur');const n=p.children[ln];if(n)n.classList.add('ce-cur')});curLine=ln}}
// own undo history: the browser's breaks on large replacements (Chromium redo drops text), and setting value resets it
let H=[],hi=-1,pend=0,prog=false;
function snap(){clearTimeout(pend);pend=0;const st={v:ta.value,s:ta.selectionStart,e:ta.selectionEnd};if(hi>=0&&H[hi].v===st.v){H[hi].s=st.s;H[hi].e=st.e;return}
H=H.slice(0,hi+1);H.push(st);let size=H.reduce((n,x)=>n+x.v.length,0);while(H.length>300||(size>2e7&&H.length>2)){size-=H.shift().v.length}hi=H.length-1}
function fire(){prog=true;ta.dispatchEvent(new Event('input',{bubbles:true}));prog=false}
function restore(st){ta.value=st.v;ta.setSelectionRange(st.s,st.e);fire();reveal(st.s)}
function undo(){if(pend)snap();if(hi>0){hi--;restore(H[hi])}}
function redo(){if(hi<H.length-1){hi++;restore(H[hi])}}
function put(text,s,e){if(pend)snap();ta.focus();ta.setRangeText(text,s,e,'end');fire();snap()}
function indent(out){const v=ta.value,s=ta.selectionStart,e=ta.selectionEnd,a=v.lastIndexOf('\n',s-1)+1,b=e>s&&v[e-1]==='\n'?e-1:e,z=v.indexOf('\n',b);const end=z<0?v.length:z,block=v.slice(a,end);
const nb=out?block.replace(/^( {1,2}|\t)/gm,''):block.replace(/^/gm,'  ');put(nb,a,end);ta.setSelectionRange(a,a+nb.length)}
function lineAt(i){const r=li.children[i];return r?r.offsetTop:0}
function reveal(s){const ln=ta.value.slice(0,s).split('\n').length-1,top=lineAt(ln);if(top<ta.scrollTop||top>ta.scrollTop+ta.clientHeight-40)ta.scrollTop=Math.max(0,top-ta.clientHeight/3)}
// find & replace
function matches(){const n=fq.value;if(!n)return[];const v=ta.value.toLowerCase(),k=n.toLowerCase(),out=[];let i=0;while((i=v.indexOf(k,i))>-1&&out.length<10000){out.push(i);i+=k.length||1}return out}
function find(dir){const M=matches(),n=fq.value.length;if(!M.length){fc.textContent=fq.value?'0 found':'';return}
let idx=-1;if(dir>0){idx=M.findIndex(x=>x>=ta.selectionEnd);if(idx<0)idx=0}else{M.forEach((x,i)=>{if(x<ta.selectionStart)idx=i});if(idx<0)idx=M.length-1}
const s=M[idx];ta.focus();ta.setSelectionRange(s,s+n);reveal(s);fc.textContent=(idx+1)+' of '+M.length;caret();fq.focus()}
function replace(all){const n=fq.value;if(!n)return;if(all){const M=matches();if(!M.length)return;let v=ta.value,r=fr.value;for(let i=M.length-1;i>=0;i--)v=v.slice(0,M[i])+r+v.slice(M[i]+n.length);put(v,0,ta.value.length);fc.textContent=M.length+' replaced';return}
if(ta.value.slice(ta.selectionStart,ta.selectionEnd).toLowerCase()===n.toLowerCase())put(fr.value,ta.selectionStart,ta.selectionEnd);find(1)}
function openFind(){fb.hidden=false;const sel=ta.value.slice(ta.selectionStart,ta.selectionEnd);if(sel&&!sel.includes('\n'))fq.value=sel;fq.focus();fq.select();if(fq.value)fc.textContent=matches().length+' found'}
function full(on){root.classList.toggle('ce-full',on);document.documentElement.classList.toggle('ce-noscroll',on);q('[data-ce=full]').textContent=on?'Exit full screen':'Full screen';render();ta.focus()}
function comment(){const v=ta.value,s=ta.selectionStart,e=ta.selectionEnd;let a=s,b=e;if(a===b){a=v.lastIndexOf('\n',s-1)+1;const z=v.indexOf('\n',s);b=z<0?v.length:z}
const t=v.slice(a,b),m=t.match(/^(\s*)<!--\s?([\s\S]*?)\s?-->(\s*)$/);const inCss=/<style\b[^>]*>(?![\s\S]*<\/style>)/i.test(v.slice(0,a));
put(m?m[1]+m[2]+m[3]:inCss?(/^\s*\/\*[\s\S]*\*\/\s*$/.test(t)?t.replace(/\/\*\s?|\s?\*\//g,''):'/* '+t+' */'):'<!-- '+t+' -->',a,b)}
root.addEventListener('click',e=>{const b=e.target.closest('[data-ce]');if(!b)return;const a=b.dataset.ce;
if(a==='wrap')setWrap(!wrap);else if(a==='format'){const f=formatHtml(ta.value);if(f!==ta.value)put(f,0,ta.value.length);ta.setSelectionRange(0,0);ta.scrollTop=0}
else if(a==='find')fb.hidden?openFind():(fb.hidden=true);else if(a==='bigger')setFs(fs+1);else if(a==='smaller')setFs(fs-1);else if(a==='full')full(!root.classList.contains('ce-full'));
else if(a==='next')find(1);else if(a==='prev')find(-1);else if(a==='replace')replace(false);else if(a==='all')replace(true);else if(a==='close'){fb.hidden=true;ta.focus()}});
fq.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();find(e.shiftKey?-1:1)}else if(e.key==='Escape'){e.preventDefault();fb.hidden=true;ta.focus()}});
fq.addEventListener('input',()=>{const n=matches().length;fc.textContent=fq.value?n+' found':''});
fr.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();replace(e.ctrlKey||e.metaKey)}else if(e.key==='Escape'){fb.hidden=true;ta.focus()}});
ta.addEventListener('keydown',e=>{const mod=e.ctrlKey||e.metaKey;
if(mod&&!e.altKey&&(e.key.toLowerCase()==='z'||e.key.toLowerCase()==='y')){e.preventDefault();e.key.toLowerCase()==='y'||e.shiftKey?redo():undo();return}
if(e.key==='Tab'&&!mod&&!e.altKey){e.preventDefault();const s=ta.selectionStart,en=ta.selectionEnd;if(e.shiftKey||ta.value.slice(s,en).includes('\n'))indent(e.shiftKey);else put('  ',s,en);return}
if(mod&&e.key.toLowerCase()==='f'){e.preventDefault();openFind();return}
if(mod&&e.key==='/'){e.preventDefault();comment();return}
if(e.altKey&&e.key.toLowerCase()==='z'){e.preventDefault();setWrap(!wrap);return}
if(e.key==='Escape'&&root.classList.contains('ce-full')){e.preventDefault();full(false);return}
if(e.key==='Enter'&&!mod&&!e.shiftKey&&!e.altKey){const v=ta.value,s=ta.selectionStart,en=ta.selectionEnd,ls=v.lastIndexOf('\n',s-1)+1,ind=(v.slice(ls,s).match(/^[ \t]*/)||[''])[0],bef=v.slice(ls,s),aft=v.slice(en,en+2);
const opens=/\{\s*$/.test(bef)||/<([a-zA-Z][\w:-]*)(?:\s[^<>]*)?>\s*$/.test(bef)&&!VOID.test((bef.match(/<([a-zA-Z][\w:-]*)(?:\s[^<>]*)?>\s*$/)||[])[1]||'')&&!/\/>\s*$/.test(bef);
e.preventDefault();if(opens&&(/^<\//.test(aft)||aft[0]==='}')){put('\n'+ind+'  \n'+ind,s,en);const c=s+1+ind.length+2;ta.setSelectionRange(c,c)}else put('\n'+ind+(opens?'  ':''),s,en)}});
ta.addEventListener('input',()=>{render();if(!prog){clearTimeout(pend);pend=setTimeout(snap,400)}});
ta.addEventListener('beforeinput',e=>{if(e.inputType==='historyUndo'||e.inputType==='historyRedo'){e.preventDefault();e.inputType==='historyUndo'?undo():redo()}});ta.addEventListener('scroll',scroll);['keyup','click','select','focus'].forEach(ev=>ta.addEventListener(ev,caret));
if('ResizeObserver'in window)new ResizeObserver(()=>render()).observe(body);else window.addEventListener('resize',render);
root.style.setProperty('--ce-fs',fs+'px');setWrap(wrap);snap();
return ta.__ce={root,render,format:()=>q('[data-ce=format]').click()}}
window.SlateCode={attach,formatHtml,formatCss,highlight:html};
})();
