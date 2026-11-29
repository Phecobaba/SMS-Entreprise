import sys,os,io,contextlib,copy
sys.path.insert(0,'/home/claude/a')
with contextlib.redirect_stdout(io.StringIO()):
    import gen as G
OUT='/home/claude/a/docs/design/app/wave2a/'
ic,badge,tbl=G.ic,G.badge,G.tbl
M=lambda x:'₦{:,}'.format(x)
# ---- nav with wave2a links ----
HREF={'Applications':'applications.html','Exam sessions':'exam-sessions.html','Candidates':'candidates.html','Entrance exams':'entrance-exams.html','Admission settings':'admission-settings.html','Students':'students.html','Parents':'parents.html','Staff HR':'staff-list-variant.html','Staff access':'../wave1/staff-access.html','Payments':'payments.html','Invoices':'invoices.html','Receipts':'receipts.html','Website settings':'website-settings.html','Fee schedule':'../wave2b1/fee-schedule.html','Payment gateway':'../wave2b1/payment-gateway.html','Results':'../wave2b1/results-review.html','Result configuration':'../wave2b1/result-configuration.html','CBT':'../wave2b1/cbt-exams.html','CBT results':'../wave2b1/cbt-results.html'}
def nav2():
    spec=[('d','Dashboard','home','../wave1/dashboard-admin.html')]
    for e in copy.deepcopy(G.ADM):
        spec.append((e[0],e[1],e[2],[(l,i,HREF.get(l,h)) for l,i,h in e[3]]))
    return spec
def head2(title):
    h=G.head_(title).replace('href="app.css">','href="../wave1/app.css"><link rel="stylesheet" href="wave2a.css">')
    return h
def foot2(js=''): return G.foot_().replace('src="app.js"','src="../wave1/app.js"').replace('</body>',js+'</body>')
def page(name,title,body,js=''): open(OUT+name,'w').write(head2(title)+body+foot2(js))
def shell(active,title,sub,main): return G.shell('admin',active,title,sub,['Admin'],main,3,G.TICK['admin'],title,'',nav2())
# ---- list builder ----
def lst(c):
    chips=''.join(f'<a class="chip" href="?status={k}" data-k="{k}">{l} <span class="n">{n}</span></a>' for k,l,n in c['chips'])
    fl=c.get('filters',[])
    sel=''.join(f'<label class="sr" for="{f[0]}">{f[1]}</label><select class="inp" id="{f[0]}" name="{f[0]}"><option value="">{f[1]}: all</option>'+(''.join(f'<optgroup label="{k}">'+''.join(f'<option>{o}</option>' for o in v)+'</optgroup>' for k,v in f[2].items()) if isinstance(f[2],dict) else ''.join(f'<option>{o}</option>' for o in f[2]))+'</select>' for f in fl)
    bulk=c.get('bulk')
    th=('<th class="ck"><label class="ckl"><input type="checkbox" id="all" aria-label="Select all"></label></th>' if bulk else '')+''.join(f'<th class="{"num " if i in c.get("num",[]) else ""}{"hm" if i in c.get("hide",[]) else ""}">{h}</th>' for i,h in enumerate(c['cols']))+'<th></th>'
    body=''
    for r in c['rows']:
        tds=(f'<td class="ck" data-l=""><label class="ckl"><input type="checkbox" class="rk"><span class="sr">Select {r["name"]}</span></label></td>' if bulk else '')
        tds+=f'<td class="name" data-l=""><a href="{r.get("href",c["detail"])}">{r["name"]}</a>'+(f'<span class="sub">{r["sub"]}</span>' if r.get('sub') else '')+'</td>'
        for i,cell in enumerate(r['cells'],1):
            tds+=f'<td data-l="{c["cols"][i]}" class="{"num " if i in c.get("num",[]) else ""}{"hm" if i in c.get("hide",[]) else ""}">{cell}</td>'
        tds+=f'<td class="vw r" data-l=""><a class="btn alt" style="min-height:44px" href="{r.get("href",c["detail"])}" aria-label="View {r.get("aria",r["name"])}">View</a></td>'
        f=r.get('f',['',''])+['','']
        body+=f'<tr data-status="{r.get("tags","")}" data-f1="{f[0]}" data-f2="{f[1]}" data-name="{r.get("q",r["name"]).lower()}">{tds}</tr>'
    alt_html=''
    A_=c.get('alt')
    if A_:
        ah=''.join(f'<th class="{"num " if i in A_.get("num",[]) else ""}">{h}</th>' for i,h in enumerate(A_['cols']))
        ab=''
        for r in A_['rows']:
            t=f'<td class="name" data-l=""><a href="{r["href"]}">{r["name"]}</a></td>'
            for i,cell in enumerate(r['cells'],1): t+=f'<td data-l="{A_["cols"][i]}" class="{"num " if i in A_.get("num",[]) else ""}">{cell}</td>'
            t+=f'<td class="vw r" data-l=""><a class="btn alt" style="min-height:44px" href="{r["href"]}" aria-label="View {r.get("aria",r["name"])}">View</a></td>'
            ab+=f'<tr data-status="{A_["key"]}" data-f1="" data-f2="" data-name="{r["q"].lower()}">{t}</tr>'
        alt_html=f'<table class="tbl" id="t2" style="display:none"><thead><tr>{ah}<th></th></tr></thead><tbody>{ab}</tbody></table>'
    names=[f[0] for f in fl]+['','']
    tot='{'+(','.join(f"'{k}':{n}" for k,l,n in c['chips']) if c['chips'] else f"'all':{c.get('total',len(c['rows']))}")+'}'
    js=f"""<script>(function(){{var p=new URLSearchParams(location.search),st=p.get('status')||'{c['default']}',q=(p.get('q')||'').toLowerCase(),tot={tot},n=0;
var ALLX='{c.get('allx','')}',N1='{names[0]}',N2='{names[1]}',f1=N1?(p.get(N1)||''):'',f2=N2?(p.get(N2)||''):'';
[].forEach.call(document.querySelectorAll('.chip'),function(x){{x.setAttribute('aria-current',x.dataset.k===st)}});
document.querySelector('[name=q]').value=p.get('q')||'';if(N1)document.getElementById(N1).value=f1;if(N2)document.getElementById(N2).value=f2;
var w=document.getElementById('list');
[].forEach.call(w.querySelectorAll('tbody tr'),function(r){{var ok=(st==='all'?(!ALLX||(' '+r.dataset.status+' ').indexOf(' '+ALLX+' ')<0):(' '+r.dataset.status+' ').indexOf(' '+st+' ')>-1)&&(!f1||r.dataset.f1.indexOf(f1)>-1)&&(!f2||r.dataset.f2.indexOf(f2)>-1)&&(!q||r.dataset.name.indexOf(q)>-1);r.hidden=!ok;if(ok)n++}});
var T2=document.getElementById('t2');if(T2){{var ex=st==='{c.get('alt',{}).get('key','')}';T2.style.display=ex?'':'none';var ax=document.getElementById('addx');if(ax)ax.style.display=ex?'':'none';document.getElementById('t1').style.display=ex?'none':''}}\nvar only=!f1&&!f2&&!q;document.getElementById('res').textContent=n?'Showing '+n+' of '+(only?tot[st]:n):'Showing 0 results';
var s=p.get('state');w.classList.remove('state-loading','state-empty');var cl=s==='loading'?'state-loading':(s==='empty'||!n?'state-empty':'');if(cl)w.classList.add(cl);if(!only)document.querySelector('.pager').style.display='none';
var bb=document.getElementById('bulk');if(bb){{var rk=[].slice.call(w.querySelectorAll('.rk')),al=document.getElementById('all');function u(){{var k=rk.filter(function(x){{return x.checked}}).length;bb.hidden=!k;document.getElementById('bn').textContent=k}}
rk.forEach(function(x){{x.addEventListener('change',u)}});al.addEventListener('change',function(){{rk.forEach(function(x){{if(!x.closest('tr').hidden)x.checked=al.checked}});u()}});document.getElementById('bclr').addEventListener('click',function(){{rk.forEach(function(x){{x.checked=false}});al.checked=false;u()}})}}}})();</script>"""
    bar=''
    if bulk: bar=f'<div class="bulkbar" id="bulk" hidden role="region" aria-label="Selected rows"><b><span id="bn">0</span> selected</b><label class="sr" for="bs">Exam session</label><select class="inp" id="bs"><option>November entrance assessment, 22 Nov 2026</option><option>December entrance assessment, 12 Dec 2026</option></select><button class="btn" type="button">Assign session</button><button class="btn ghost" type="button" id="bclr">Clear</button></div>'
    top=f'<div class="pagehead"><div></div>'+(f'<a class="btn" href="{c["addhref"]}">{ic("plus")}{c["add"]}</a>' if c.get('add') else '')+(f'<a class="btn alt" id="addx" style="display:none" href="{c["alt"]["add"][1]}">{c["alt"]["add"][0]}</a>' if c.get('alt',{}).get('add') else '')+'</div>'
    filt=f'''<section class="filters" aria-label="Filters"><form method="get" action="">{('<div class="chiprow" role="group" aria-label="'+c.get("chipname","Status")+'">'+chips+'</div>') if c['chips'] else ''}
<div class="fbar"><label class="srch"><span class="sr">{c["search"]}</span>{ic("search")}<input class="inp" type="search" name="q" placeholder="{c["search"]}"></label>
{('<a class="btn alt filtbtn" href="#filters">'+ic("filter")+'Filters</a><div class="fsheet" id="filters"><div class="sheet"><div class="sheet-h"><span>Filters</span><a href="#top">'+ic("x")+'Close</a></div><div class="fsel">'+sel+'</div><div class="sheet-a"><button class="btn" type="submit">Apply</button><a class="btn alt" href="?">Clear</a></div></div></div>') if fl else ''}
<button class="btn alt inl" type="submit">Search</button><a class="clear inl" href="?">Clear filters</a></div></form><p class="resline" id="res" aria-live="polite">Showing {len(c["rows"])} of {c["chips"][0][2] if c["chips"] else c.get("total",len(c["rows"]))}</p></section>'''
    main=c.get('intro','')+top+filt+f'''<div class="rows" id="list"><table class="tbl" id="t1"><thead><tr>{th}<th></th></tr></thead><tbody>{body}</tbody></table>{alt_html}<div class="skel" aria-hidden="true"><i></i><i></i><i></i><i></i></div><div class="noresult" role="status"><b>Nothing matches these filters.</b><a class="btn alt" href="?">Clear filters</a></div></div>{bar}
<nav class="pager" aria-label="Pages"><a href="#" aria-disabled="true">Previous</a><a href="#" aria-current="page">1</a><a href="#">2</a><a href="#">3</a><span>&hellip;</span><a href="#">7</a><a href="#">Next</a></nav>'''
    main=main.replace('<thead><tr>'+th+'<th></th></tr></thead>','<thead><tr>'+th+'</tr></thead>')
    page(c['file'],c['title'],shell(c['active'],c['title'],c['sub'],main),js)
# ---- record builder ----
def rec(c):
    sm=''.join(f'<div><dt>{a}</dt><dd>{b}</dd></div>' for a,b in c['sum'])
    pri=c.get('pri');prih=''
    if pri: prih=(f'<a class="btn" href="{pri[1]}">{pri[0]}</a>' if len(pri)==2 else f'<a class="btn" aria-disabled="true" href="#" tabindex="-1">{pri[0]}</a>')
    sec=''.join(f'<a class="btn alt" href="{s[1] if isinstance(s,tuple) else "#"}">{s[0] if isinstance(s,tuple) else s}</a>' for s in c.get('sec',[]))
    conf=''
    for i,(lbl,txt,btn) in enumerate(c.get('conf',[])):
        sec+=f'<a class="btn alt" href="#k{i}">{lbl}</a>';conf+=f'<div class="confirm neutral" id="k{i}" role="alertdialog" aria-labelledby="kq{i}"><p id="kq{i}">{txt}</p><div class="agroup"><button class="btn" type="button">{btn}</button><a class="btn alt" href="#top">Cancel</a></div></div>'
    dz=''
    if c.get('danger'):
        d=c['danger'];dz=f'<div class="danger-zone"><h3>Careful</h3><a class="btn danger" href="#cd">{d[0]}</a><div class="confirm" id="cd" role="alertdialog" aria-labelledby="cdq"><p id="cdq">{d[1]}</p><div class="agroup"><button class="btn danger" type="button">{d[0]}</button><a class="btn alt" href="#top">Cancel</a></div></div></div>'
    rel=''.join(f'<section class="card" style="margin-top:16px"><h2>{t}</h2>{h}</section>' for t,h in c.get('rel',[]))
    main=f'''<a class="crumb" href="{c['back']}">&larr; Back to {c['list']}</a><div class="chips" style="margin-bottom:16px">{c['badges']}</div>{c.get('note','')}
<section class="card"><h2>Summary</h2><dl class="summary">{sm}</dl></section>{c.get('extra','')}
<section class="card" style="margin-top:16px"><h2>Actions</h2><div class="agroup">{prih}{sec}</div>{conf}{c.get('hint','')}{dz}</section>{rel}'''
    page(c['file'],c['name'],shell(c['active'],c['name'],c['sub'],main))
# ---- form builder ----
def fld(l,n,t='text',v='',hint='',err='',opts=None,full=False,req=True):
    e=f'<p class="msg" id="{n}-e">{err}</p>' if err else ''
    h=f'<p class="help" id="{n}-h">{hint}</p>' if hint else ''
    d=f' aria-describedby="{n}-e" aria-invalid="true"' if err else (f' aria-describedby="{n}-h"' if hint else '')
    if opts is not None: inp=f'<select class="inp" id="{n}" name="{n}"{d}>'+''.join(f'<option{" selected" if o==v else ""}>{o}</option>' for o in opts)+'</select>'
    elif t=='area': inp=f'<textarea class="inp" id="{n}" name="{n}"{d}>{v}</textarea>'
    else: inp=f'<input class="inp" id="{n}" name="{n}" type="{t}" value="{v}"{d}>'
    return f'<div class="field{" err" if err else ""}{" full" if full else ""}"><label for="{n}" style="font-weight:700;display:block;margin-bottom:6px">{l}{"" if req else " <span class=muted style=font-weight:400>(optional)</span>"}</label>{inp}{h}{e}</div>'
def sw(l,n,on=False,hint=''): return f'<label class="switch"><input type="checkbox" role="switch" name="{n}"{" checked" if on else ""}><span class="sw"></span><span>{l}{("<small>"+hint+"</small>") if hint else ""}</span></label>'
def form(c):
    st=c.get('state','')
    errs=c.get('errors',[])
    es=''
    if st=='errors': es='<div class="errsum" role="alert"><b>Please fix '+str(len(errs))+' things before saving.</b><ul>'+''.join(f'<li><a href="#{k}">{m}</a></li>' for k,m in errs)+'</ul></div>'
    sv=f'<div class="alert ok" role="status">{ic("tick")}{c["saved"]}</div>' if st=='saved' else ''
    fs=''.join(f'<fieldset class="fset"><legend>{lg}</legend>'+(f'<p class="note">{nt}</p>' if nt else '')+f'<div class="fgrid">{"".join(fl)}</div></fieldset>' for lg,nt,fl in c['sets'])
    main=f'<a class="crumb" href="{c["back"]}">&larr; Back to {c["list"]}</a>{sv}{es}{c.get("pre","")}<form method="post" action="#" novalidate>{fs}<div class="formfoot"><button class="btn" type="submit">Save</button><a href="{c["back"]}">Cancel</a></div></form>'
    page(c['file'],c['title'],shell(c['active'],c['title'],c['sub'],main))

CLASSES={'Early Years':['Kindergarten/Creche','Nursery 1','Nursery 2','Nursery 3'],'Primary School':['Primary 1','Primary 2','Primary 3','Primary 4','Primary 5','Primary 6'],'Secondary School':['JSS 1','JSS 2','JSS 3','SS 1','SS 2','SS 3']}
ADMIT={k:[c for c in v if c!='SS 3'] for k,v in CLASSES.items()}
def fgroups(l,n,groups,v='',err='',full=False):
    e=f'<p class="msg" id="{n}-e">{err}</p>' if err else ''
    d=f' aria-describedby="{n}-e" aria-invalid="true"' if err else ''
    o='<option value="">Choose a class</option>'+''.join(f'<optgroup label="{k}">'+''.join(f'<option{" selected" if x==v else ""}>{x}</option>' for x in vs)+'</optgroup>' for k,vs in groups.items())
    return f'<div class="field{" err" if err else ""}{" full" if full else ""}"><label for="{n}" style="font-weight:700;display:block;margin-bottom:6px">{l}</label><select class="inp" id="{n}" name="{n}"{d}>{o}</select>{e}</div>'
def picker(kind='parent',state='results',pid='pk',err=''):
    lab={'parent':'Search parent by name or email','student':'Search student by name'}[kind]
    q={'results':'Okonkwo' if kind=='parent' else 'Okafor','none':'Zxq'}.get(state,'')
    P={'parent':[('Mrs Ngozi Okonkwo','ngozi.okonkwo@example.com'),('Mr Chidi Okonkwo','chidi.okonkwo@example.com'),('Mrs Obiageli Okonkwo','obiageli.okonkwo@example.com')],'student':[('Amara Okafor','Primary 4 A'),('Kelechi Okafor','JSS 2 B'),('Nkem Okafor','Nursery 3 A')]}[kind]
    who=lambda a,b:f'<div class="pk-who"><b>{a}</b><span>{b}</span></div>'
    if state=='linked':
        a,b=P[0]
        return f'<div class="picker" id="{pid}"><div class="pk-linked">{who(a,b)}<form method="post" action="#"><button class="btn alt" type="submit" aria-label="Remove {a}">Remove</button></form></div></div>'
    inv=(' aria-invalid="true" aria-describedby="'+pid+'-e"') if err else ''
    em=('<p class="msg" id="'+pid+'-e">'+err+'</p>') if err else ''
    h='<div class="picker" id="'+pid+'"><form method="get" action="#'+pid+'" role="search"><label for="'+pid+'-q" class="pk-l">'+lab+'</label><div class="pk-row"><input class="inp" id="'+pid+'-q" name="pq" type="search" minlength="2" autocomplete="off" value="'+q+'"'+inv+'><button class="btn" type="submit">Search</button></div><p class="help">Type at least 2 characters. At most 20 matches are shown.</p>'+em+'</form>'
    if state=='results':
        h+='<ul class="pk-list" aria-label="Matches">'+''.join(f'<li>{who(a,b)}<form method="post" action="#"><button class="btn alt" type="submit" aria-label="Link {a}">Link</button></form></li>' for a,b in P)+f'</ul><p class="help">Showing {len(P)} matches.</p>'
    if state=='none':
        h+=f'<div class="pk-empty" role="status"><b>No {kind} found</b><p class="help">Check the spelling, or try the {"email address" if kind=="parent" else "surname"}.</p>'+('<a class="btn alt" href="../wave2b1/parent-form.html">Create a new parent</a>' if kind=='parent' else '')+'</div>'
    return h+'</div>'
def pdet(label,inner): return f'<details class="picker-d"><summary class="btn alt">{label}</summary>{inner}</details>'
