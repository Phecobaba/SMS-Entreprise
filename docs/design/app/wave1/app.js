(function(){
var d=document,h=d.documentElement;
// ticker pause (button is the only control; the strip is also static under reduced motion)
var tk=d.querySelector('.ticker'),pz=d.querySelector('.pz');
if(tk&&pz){var rm=matchMedia('(prefers-reduced-motion: reduce)').matches;
  function set(p){tk.classList.toggle('paused',p);pz.setAttribute('aria-pressed',p);pz.setAttribute('aria-label',p?'Play latest items':'Pause latest items');var tt=pz.querySelector('.pzt');if(tt)tt.textContent=p?'Play':'Pause';pz.querySelector('use').setAttribute('href',p?'#i-play':'#i-pause')}
  set(rm);pz.addEventListener('click',function(){set(!tk.classList.contains('paused'))});}
// tabs: My teaching | Head | Admin (phones only; blocks stay stacked without JS)
[].forEach.call(d.querySelectorAll('.tabs'),function(tabs){var bs=[].slice.call(tabs.querySelectorAll('[role=tab]'));
  function pick(b){bs.forEach(function(x){var on=x===b;x.setAttribute('aria-selected',on);x.tabIndex=on?0:-1;d.getElementById(x.getAttribute('aria-controls')).classList.toggle('on',on)})}
  bs.forEach(function(b){b.addEventListener('click',function(){pick(b)});b.addEventListener('keydown',function(e){var i=bs.indexOf(b);if(e.key==='ArrowRight'||e.key==='ArrowLeft'){var n=bs[(i+(e.key==='ArrowRight'?1:bs.length-1))%bs.length];n.focus();pick(n)}})});
  pick(bs[0]);});
// show/hide password
[].forEach.call(d.querySelectorAll('.eye'),function(b){b.addEventListener('click',function(){var i=b.parentNode.querySelector('input'),s=i.type==='password';i.type=s?'text':'password';b.setAttribute('aria-pressed',s);b.setAttribute('aria-label',s?'Hide password':'Show password');b.querySelector('use').setAttribute('href',s?'#i-eyeoff':'#i-eye')})});
// sign-in button loading state
var f=d.querySelector('form[data-load]');
if(f)f.addEventListener('submit',function(e){e.preventDefault();var b=f.querySelector('button[type=submit]');b.disabled=true;b.innerHTML='<span class="spin" aria-hidden="true"></span> Signing in';});
// Esc closes drawer and More sheet
addEventListener('keydown',function(e){if(e.key==='Escape'&&/^#(nav|more)$/.test(location.hash))location.hash='#top'});
})();
