import os,re
OUT='/home/claude/a/docs/design/app/wave1/'
SCHOOL="Oakfield International Schools"
MARK='../assets/brand/oakfield_mark_transparent.png';FULL='../assets/brand/oakfield_logo_transparent_full.png'
PHOTO='../../landing/assets/photos/00_HERO_owner_pick_building_exterior.jpg'
IC={
'home':'M3 11l9-8 9 8v10H4a1 1 0 0 1-1-1z M9 21v-7h6v7','cap':'M2 9l10-5 10 5-10 5z M6 11.5V16c0 1.5 3 3 6 3s6-1.5 6-3v-4.5',
'books':'M4 4h4v16H4z M10 4h4v16h-4z M16 6l4-1 2 14-4 1z','clip':'M9 3h6v4H9z M6 5h3 M15 5h3v16H6V5 M9 12h6 M9 16h4',
'up':'M12 20V5 M5 12l7-7 7 7','file':'M6 3h8l4 4v14H6z M14 3v4h4 M9 12h6 M9 16h6','sliders':'M4 7h10 M18 7h2 M4 17h2 M10 17h10 M14 5v4 M6 15v4',
'monitor':'M3 5h18v11H3z M8 20h8 M12 16v4','chart':'M5 20V10 M12 20V4 M19 20v-7','cal':'M4 6h16v14H4z M4 10h16 M8 3v4 M16 3v4 M8 14h2 M13 14h3',
'bell':'M6 17v-6a6 6 0 0 1 12 0v6l2 2H4z M10 21h4','pencil':'M4 20l1-5L16 4l4 4L9 19z M14 6l4 4','badge':'M4 5h16v14H4z M9 11a2 2 0 1 0 0-.01 M13 10h4 M13 14h4 M6 17c0-1.5 1.5-2.5 3-2.5s3 1 3 2.5',
'users':'M9 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6z M3 20c0-3 3-5 6-5s6 2 6 5 M16 6a3 3 0 0 1 0 6 M18 15c2 .6 3 2.3 3 5','inbox':'M4 13l2-8h12l2 8v6H4z M4 13h5l1 2h4l1-2h5',
'card':'M3 6h18v12H3z M3 10h18 M7 15h3','plus':'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z M12 8v8 M8 12h8','ok':'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z M8 12l3 3 5-6',
'tag':'M3 3h8l10 10-8 8L3 11z M7.5 7.5h.01','receipt':'M6 3h12v18l-3-2-3 2-3-2-3 2z M9 8h6 M9 12h6','alert':'M12 4l9 16H3z M12 10v4 M12 17h.01',
'globe':'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z M3 12h18 M12 3c3 3 3 15 0 18 M12 3c-3 3-3 15 0 18','user':'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8z M4 21c0-4 4-6 8-6s8 2 8 6',
'out':'M10 4H5v16h5 M15 8l4 4-4 4 M19 12H9','school':'M3 10l9-6 9 6 M5 10v10h14V10 M10 20v-5h4v5','layers':'M12 3l9 5-9 5-9-5z M3 13l9 5 9-5','book':'M5 4h11a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3z M5 17a3 3 0 0 1 3-3h11',
'enote':'M6 3h12v18H6z M10 3v18 M13 8h3','menu':'M4 7h16 M4 12h16 M4 17h16','more':'M5 12h.01 M12 12h.01 M19 12h.01','chev':'M9 6l6 6-6 6',
'eye':'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6z','eyeoff':'M3 3l18 18 M10 6.2A9 9 0 0 1 12 5c6 0 10 7 10 7a17 17 0 0 1-3 3.8 M6.3 7.5A17 17 0 0 0 2 12s4 7 10 7a9 9 0 0 0 4-1',
'pause':'M8 5v14 M16 5v14','play':'M7 4l12 8-12 8z','help':'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 .9-1 1.7 M12 17h.01',
'lock':'M5 11h14v10H5z M8 11V7a4 4 0 0 1 8 0v4','clock':'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z M12 7v5l3 2','x':'M6 6l12 12 M18 6L6 18','search':'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14z M21 21l-5-5','filter':'M3 5h18l-7 8v6l-4-2v-4z','gear':'M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6z M12 2v3 M12 19v3 M2 12h3 M19 12h3 M5 5l2 2 M17 17l2 2 M19 5l-2 2 M7 17l-2 2','shield':'M12 3l8 3v6c0 5-4 8-8 9-4-1-8-4-8-9V6z','log':'M5 4h14v16H5z M9 9h6 M9 13h6 M9 17h3','hash':'M5 9h14 M5 15h14 M10 4L8 20 M16 4l-2 16','globe2':'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z M3 12h18','userplus':'M10 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z M2 21c0-4 4-6 8-6 M18 14v6 M15 17h6','grad':'M3 9l9-5 9 5-9 5z M7 12v5c0 1 2.5 2 5 2s5-1 5-2v-5','tick':'M5 12l5 5 9-10','info':'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z M12 11v6 M12 7.5h.01'}
def sprite():
    s=''.join(f'<symbol id="i-{k}" viewBox="0 0 24 24"><path d="{v}"'+(' stroke-width="3"' if k=='more' else '')+'/></symbol>' for k,v in IC.items())
    return f'<svg width="0" height="0" style="position:absolute" aria-hidden="true">{s}</svg>'
def ic(n,c=''): return f'<svg class="ico {c}" aria-hidden="true"><use href="#i-{n}"/></svg>'
def badge(t,c=''): return f'<span class="badge {c}">{t}</span>'
GREET='Good afternoon'
# ---------- navigation specs ----------
ADM=[('g','Academics','cap',[('Academics','cap','#'),('Bulk subjects','books','#'),('Teacher assignments','clip','#'),('Promotion','up','#')]),
 ('g','Results and exams','file',[('Results','file','#'),('Result configuration','sliders','#'),('CBT','monitor','#'),('CBT results','chart','#')]),
 ('g','Classwork','pencil',[('Assignments','pencil','#'),('E-Notes','enote','#')]),
 ('g','Attendance','cal',[('Attendance','cal','#'),('Alerts','clock','#')]),
 ('g','Admissions','inbox',[('Applications',None,'list-page-applications.html'),('Exam sessions',None,'#'),('Candidates',None,'#'),('Entrance exams',None,'#'),('Admission settings',None,'#')]),
 ('g','People','users',[('Students','grad','#'),('Parents','users','#'),('Staff HR','badge','list-page.html'),('Create staff account','userplus','#'),('Staff access','shield','staff-access.html')]),
 ('g','Fees','card',[('Payments','card','#'),('Invoices','receipt','#'),('Receipts','ok','#'),('Fee schedule','tag','#'),('Payment gateway','layers','#')]),
 ('g','School setup','gear',[('School Profile','school','#'),('Website settings','globe','#'),('Sign-in rules','lock','#'),('Activity log','log','#')])]
HEAD=[('g','Academics','cap',[('Classes','school','#'),('Levels','layers','#'),('Subjects','book','#'),('Bulk subjects','books','#'),('Teacher assignments','clip','#'),('Promotion','up','#')]),
 ('d','Attendance','cal','#'),
 ('g','People','users',[('Students','grad','#'),('Staff','badge','list-page.html'),('Parents','users','#')]),
 ('g','Admissions','inbox',[(x,None,'#') for x in ['Applications','Exam sessions','Candidates','Entrance exams','Admission settings']]),
 ('g','Results','file',[('Results','file','#'),('Result configuration','sliders','#')])]
TEACH=[('g','Class work','cal',[('Classes','school','#'),('Attendance','cal','#'),('Assignments','pencil','#'),('E-Notes','enote','#')]),('g','Results and exams','file',[('Results','file','#'),('CBT results','chart','#')])]
def N(role,multi=None):
    dash=('d','Dashboard','home',f'dashboard-{ {"admin":"admin","head":"head","teacher":"teacher"}.get(role,role)}.html')
    if role=='admin': return [dash]+ADM
    if role=='head': return [dash]+HEAD
    if role=='teacher': return [dash]+TEACH
    if role=='bursar': return [dash,('g','Fees','card',[('Payments','card','#'),('Invoices','receipt','#'),('Receipts','ok','#'),('Fee schedule','tag','#')]),('d','Parents','users','#')]
    if role=='parent': return [dash,('d','Results','file','#'),('d','Attendance','cal','#'),('d','Fees','card','#'),('d','Assignments','pencil','#'),('d','My details','user','#')]
    if role=='student': return [dash,('d','Exams','monitor','#'),('d','Results','file','#'),('d','Assignments','pencil','#'),('d','Attendance','cal','#'),('d','Fees','card','#'),('d','E-Notes','enote','#'),('d','Account','user','#')]
    if role=='candidate': return [('d','My Admission','inbox','dashboard-candidate.html'),('d','My Exams','monitor','#')]
    if role=='teacher-head': return [dash]+[('r','Teaching')]+TEACH+[('r','Head')]+HEAD
    if role=='admin-teacher': return [dash]+[('r','Teaching')]+TEACH+[('r','Admin')]+ADM
BAR={'admin':[('Home','Dashboard',None,{'Dashboard'}),('Results','Results',None,{'Results','Result configuration','CBT','CBT results'}),('Admissions','Applications','inbox',{'Applications','Exam sessions','Candidates','Entrance exams','Admission settings'}),('Fees','Payments','card',{'Payments','Invoices','Receipts','Fee schedule','Payment gateway'})],
'head':[('Home','Dashboard',None,{'Dashboard'}),('Results','Results',None,{'Results','Result configuration'}),('Attendance','Attendance',None,{'Attendance'}),('Students','Students',None,{'Students'})],
'teacher':[('Home','Dashboard',None,{'Dashboard'}),('Attendance','Attendance',None,{'Attendance'}),('Scores','Results',None,{'Results'}),('Classes','Classes',None,{'Classes'})],
'bursar':[('Home','Dashboard',None,{'Dashboard'}),('Payments','Payments',None,{'Payments'}),('Invoices','Invoices',None,{'Invoices'}),('Receipts','Receipts',None,{'Receipts'})],
'parent':[('Home','Dashboard',None,{'Dashboard'}),('Results','Results',None,{'Results'}),('Fees','Fees',None,{'Fees'}),('Attendance','Attendance',None,{'Attendance'})],
'student':[('Home','Dashboard',None,{'Dashboard'}),('Assignments','Assignments',None,{'Assignments'}),('Exams','Exams',None,{'Exams'}),('Results','Results',None,{'Results'})],
'candidate':[('My Admission','My Admission',None,{'My Admission'}),('My Exams','My Exams',None,{'My Exams'})],
'teacher-head':[('Home','Dashboard',None,{'Dashboard'}),('Attendance','Attendance',None,{'Attendance'}),('Scores','Results',None,{'Results'}),('Classes','Classes',None,{'Classes'})],
'admin-teacher':[('Home','Dashboard',None,{'Dashboard'}),('Attendance','Attendance',None,{'Attendance'}),('Results','Results',None,{'Results'}),('Admissions','Applications','inbox',{'Applications','Exam sessions','Candidates','Entrance exams','Admission settings'})]}
def flat(spec):
    out=[]
    for e in spec:
        if e[0]=='d': out.append((e[1],e[2],e[3]))
        elif e[0]=='g': out+= [(l,i or 'inbox',h) for l,i,h in e[3]]
    return out
def nav_html(spec,active):
    h=''
    for e in spec:
        if e[0]=='r': h+=f'<p class="rolelbl">{e[1]}</p>'
        elif e[0]=='d': h+=f'<a href="{e[3]}"'+(' aria-current="page"' if e[1]==active else '')+f'>{ic(e[2])}<span>{e[1]}</span></a>'
        else:
            op=' open' if any(x[0]==active for x in e[3]) else ''
            subs=''.join(f'<a href="{x[2]}"'+(' aria-current="page"' if x[0]==active else '')+f'>{ic(x[1]) if x[1] else ""}<span>{x[0]}</span></a>' for x in e[3])
            h+=f'<details{op}><summary>{ic(e[2])}<span>{e[1]}</span>{ic("chev","chev")}</summary><div>{subs}</div></details>'
    return h
def bar_more(role,spec,active,sfx):
    fl={n:(n,i,h) for n,i,h in flat(spec)}
    bar=''
    for disp,navl,icon,match in BAR[role]:
        n,i,h=fl[navl];cur=' aria-current="page"' if active in match else ''
        bar+=f'<a href="{h}"{cur}>{ic(icon or i)}<span>{disp}</span></a>'
    bar+=f'<a href="#more{sfx}">{ic("more")}<span>More</span></a>'
    sheet=f'<div class="more" id="more{sfx}"><div class="sheet" role="dialog" aria-label="More"><div class="sheet-top"><h2>More</h2><a class="btn ghost" href="#top{sfx}">{ic("x")}Close</a></div><nav class="nav on-light" aria-label="All sections">{nav_html(spec,active)}</nav><div class="sheet-foot"><a href="#">{ic("user")}Account</a><a href="#">{ic("out")}Sign out</a></div></div></div>'
    return f'<nav class="bar" aria-label="Main">{bar}</nav>',sheet
TICK={'admin':['<b>Payment received:</b> Demo Student, ₦2,500 (bank teller)','<b>Admission offer</b> extended to Demo Candidate'],
'head':['<b>Admission offer</b> extended to Demo Candidate'],'teacher':['<b>New assignment:</b> Fractions practice is due in four days.'],
'bursar':['<b>Payment recorded:</b> Demo Student, ₦2,500, receipt QA-RCT-2026-001'],'parent':['<b>New assignment:</b> Fractions practice is due in four days.'],'student':['<b>New assignment:</b> Fractions practice is due in four days.'],
'candidate':['<b>Admission offer:</b> please respond by 22 Nov 2026']}
def ticker(items):
    t=''.join(f'<span>{i}</span>' for i in items)
    return f'<div class="ticker" role="region" aria-label="Latest items"><div class="lbl">{ic("bell")}Latest</div><div class="view"><div class="track">{t}</div></div><button class="pz" type="button" aria-pressed="false" aria-label="Pause latest items">{ic("pause")}<span class="pzt">Pause</span></button></div>'
def head_(title,extra=''):
    return f'<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{title} | {SCHOOL}</title><script>document.documentElement.classList.add("js")</script><link rel="stylesheet" href="app.css">{extra}</head><body id="top">{sprite()}'
def foot_(): return '<script src="app.js" defer></script></body></html>'
def logo(): return f'<img class="logo" src="{MARK}" alt="" width="40" height="40">'
def shell(role,active,who,sub,chips,main,notif,tick,title,sfx='',spec=None):
    spec=spec or N(role)
    bar,sheet=bar_more(role,spec,active,sfx)
    ch=''.join(badge(c,'role') for c in chips)
    foot=f'<div class="sidefoot"><a href="#">{ic("user")}<span>Account</span></a><a href="#">{ic("out")}<span>Sign out</span></a></div>'
    return f'''{ticker(tick)}<div class="app" id="top{sfx}"><aside class="side" id="nav{sfx}" aria-label="Menu"><div class="sidehead"><a class="brand" href="#">{logo()}<b>{SCHOOL}</b></a><a class="drawer-x" href="#top{sfx}" aria-label="Close menu">{ic("x")}</a></div><nav class="nav" aria-label="Sections">{nav_html(spec,active)}</nav>{foot}</aside><a class="scrim" href="#top{sfx}" aria-label="Close menu"></a>
<div class="main"><header class="top"><a class="btn alt menu-btn" href="#nav{sfx}" style="min-width:44px;padding:0 12px">{ic("menu")}<span>Menu</span></a><div class="who"><h1>{who}</h1><div class="ctx"><span>{sub}</span><span class="chips">{ch}</span></div></div><a class="bell" href="#" aria-label="Notifications, {notif} unread">{ic("bell")}<span class="n">{notif}</span></a></header>
<main id="main{sfx}">{main}</main></div>{bar}</div>{sheet}'''
# ---------- content blocks ----------
def tip(txt,i): return f'<span class="tipwrap"><button class="tip" type="button" aria-label="What is this?" aria-describedby="tp{i}">{ic("help")}</button><span class="tipbox" role="tooltip" id="tp{i}">{txt}</span></span>'
def stat(k,v,small='',t='',cls=''): return f'<div class="stat{" wide" if "<dl>" in small else ""}"><div class="k">{k}{t}</div>'+(f'<div class="v {cls}">{v}</div>' if v else '')+f'{small}</div>'
def att(m,a): return f'<dl><div><dt>Morning</dt><dd>{m}</dd></div><div><dt>Afternoon</dt><dd>{a}</dd></div></dl>'
def notice(txt,sub='',href='#',label='View'): return f'<div class="notice" role="status">{ic("alert")}<p>{txt}{("<small>"+sub+"</small>") if sub else ""}</p><a class="go" href="{href}">{label}</a></div>'
def lock(txt,sub): return f'<div class="notice lock" role="status">{ic("lock")}<p>{txt}<small>{sub}</small></p><a class="btn" href="#">View fees</a></div>'
def seg(): return f'<div><div class="seg" role="group" aria-label="Section"><a href="#" aria-current="true">All</a><a href="#">Primary School</a><a href="#">Secondary School</a></div><span class="segnote">Every figure and list follows this selection.</span></div>'
def attn(items): return '<ul class="list">'+''.join(f'<li><a href="#"><span>{a}</span>{("<b>"+str(b)+"</b>") if b is not None else ic("chev")}</a></li>' for a,b in items)+'</ul>'
def tbl(head,rows,rcol=-1):
    th=''.join(f'<th{" class=r" if i==rcol else ""}>{h}</th>' for i,h in enumerate(head))
    tr=''.join('<tr>'+''.join(f'<td data-l="{head[i] if head[i] else ""}"{" class=r" if i==rcol else ""}>{c}</td>' for i,c in enumerate(r))+'</tr>' for r in rows)
    return f'<table class="tbl"><thead><tr>{th}</tr></thead><tbody>{tr}</tbody></table>'
def sect(title,inner,link=None):
    l=f'<a href="#">{link}</a>' if link else ''
    return f'<section class="card"><div class="cardhead"><h2>{title}</h2>{l}</div>{inner}</section>'
EMPTY=lambda t,s,i='ok': f'<div class="empty">{ic(i)}<div><b>{t}</b>{s}</div></div>'
REVIEW='<a class="btn alt" href="#">Review</a>'
def admin_main():
    return seg()+f'''<div class="stats" style="margin-top:12px">{stat("Students","2")}{stat("Teachers assigned","1",'<p class="xs muted">Each teacher is counted once across sections.</p>',tip("Each teacher is counted once, even if they work in more than one Section.",1))}{stat("Attendance today","",att("0 of 1 marked","0 of 1 marked"),tip("Classes whose roll has been marked so far today, morning and afternoon.",2))}{stat("Unpaid tuition invoices","₦45,000","",tip("The total still owed on tuition invoices that have been issued.",3),"money")}</div>
<h2 style="margin-bottom:12px">Quick actions</h2><div class="actions three"><a class="tile pri" href="#"><small>Applications and offers</small><span class="tl">{ic("inbox")}Admissions</span></a><a class="tile" href="#"><small>People and records</small>Staff HR</a><a class="tile" href="#"><small>Fees and receipts</small>Invoices</a></div><section class="card" style="margin-bottom:24px"><h2>Needs attention</h2>{attn([("Results awaiting approval",1),("Rolls not marked by their deadline today",0),("Admission offers awaiting a reply",1),("Alert times and sessions not held",None)])}</section>
{sect("Results awaiting approval",tbl(["Class and subject","Section","Teacher","Submitted",""],[["Primary 4 A · English Language",badge("Primary School","info"),"Demo Teacher","Sun 15 Nov, 13:59",REVIEW]],4))}'''
def head_main(empty=False):
    res=EMPTY("Nothing is waiting","Submitted results appear here for approval.") if empty else tbl(["Class and subject","Teacher","Submitted",""],[["JSS 1 A · Mathematics","Demo Teacher","Sun 15 Nov, 13:59",REVIEW]],3)
    return f'''<div class="stats">{stat("Students","0")}{stat("Teachers assigned","1","",tip("Each teacher is counted once across the Sections you lead.",1))}{stat("Attendance today",'',att("—","—"),tip("Classes whose roll has been marked so far today.",2))}{stat("Results awaiting approval","0" if empty else "1")}</div>
{sect("Results awaiting your approval",res)}<div style="height:16px"></div>
<div class="grid2"><section class="card"><div class="cardhead"><h2>Attendance alerts</h2><a href="#">All alerts</a></div>{EMPTY("All rolls marked","Every class roll due so far today is marked.")}</section>
<section class="card"><h2>Admissions and attendance</h2>{attn([("Admission offers awaiting a reply",1),("Alert times and sessions not held",None)])}</section></div>'''
def teacher_main(empty=False):
    teach=f'<div class="grid2"><section class="card"><h2>Form arms</h2><p class="muted">You are not a form teacher yet.</p></section><section class="card"><h2>Assigned subjects</h2><p class="muted">No subjects are assigned to you yet.</p></section></div>' if empty else f'<div class="grid2"><section class="card"><h2>Form arms</h2><ul class="list"><li>Primary 4 A</li><li>JSS 1 A</li></ul></section><section class="card"><h2>Assigned subjects</h2><ul class="list"><li>Mathematics · Primary 4</li><li>English Language · Primary 4</li><li>Mathematics · JSS 1</li></ul></section></div>'
    ro=EMPTY("No class roll yet","Class rolls appear here once a class is assigned to you.","info") if empty else tbl(["Student","Status"],[["Demo Student",badge("Not marked","warn")],["Chidinma Review Pupil",badge("Not marked","warn")]],1)
    return f'''<div class="actions"><a class="btn" href="#">{ic("tick")}Mark attendance</a><a class="btn alt" href="#">{ic("pencil")}Enter scores</a></div>
<div class="stats">{stat("Students","0" if empty else "2")}{stat("Attendance today","",att("Not marked","Not marked"))}{stat("Pending","0" if empty else "1")}</div>
<h2 style="margin-bottom:12px">Your teaching</h2>{teach}{sect("Class roster"+("" if empty else " · Primary 4 A"),ro)}'''
def bursar_main():
    return f'''<div class="stats">{stat("Outstanding (term invoices)","₦45,000","","","money")}{stat("Collected this term","₦2,500")}{stat("Not invoiced","1")}{stat("Awaiting approval","1")}</div>
<div class="actions"><a class="tile pri" href="#"><small>Open an invoice</small><span class="tl">{ic("plus")}Record a payment</span></a><a class="tile" href="#"><small>Term fees</small>Generate invoices</a><a class="tile" href="#"><small>Late enrolments</small>Not invoiced</a></div>
{sect("Recent payments",tbl(["Student","Receipt and method","Date","Amount"],[["Demo Student","QA-RCT-2026-001 · Bank teller","Tue 10 Nov","₦2,500"]],3),"All payments")}'''
def child(): return f'<div class="card" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px"><span class="badge role" style="width:44px;height:44px;border-radius:50%;justify-content:center;font-size:1.1rem">D</span><div style="flex:1;min-width:160px"><p class="xs muted">Viewing student</p><b style="font:700 1.1rem var(--serif)">Demo Student</b><p class="sm muted">Primary 4 A · Primary School</p></div><label class="sr" for="kid">Switch child</label><select class="inp" id="kid" style="width:auto;min-width:150px"><option>Demo Student</option><option>Zainab Demo</option></select></div>'
def parent_main():
    return child()+lock("Demo Student’s results and attendance are locked.","They open after the latest tuition invoice is verified paid.")+f'''<div class="stats">{stat("Attendance",ic("lock")+" Locked","","","lock")}{stat("Assignments due","0")}{stat("Fees outstanding","₦45,000","","","money")}</div>
<div class="grid2">{sect("Report cards",tbl(["Term","Compiled","Status"],[["First Term","15 Nov 2026",badge("Payment required","warn")]],2),"All results")}{sect("Fees",tbl(["Invoice","Due","Amount","Status"],[["School trip","8 Nov","₦2,500",badge("Paid","ok")],["First Term fees","15 Dec","₦45,000",badge("Unpaid","warn")]],3),"All invoices")}</div>{sect("Assignments",EMPTY("No assignments yet","Assignments from your child’s teachers appear here.","info"),"See all")}'''
def student_main():
    return lock("Results and attendance are locked.","They open once the latest tuition invoice is paid. Ask a parent or guardian to pay, or pay it yourself.")+f'''<div class="stats">{stat("Attendance",ic("lock")+" Locked","","","lock")}{stat("Assignments due","0")}{stat("Fees outstanding","₦45,000","","","money")}</div>
{sect("My exams",tbl(["Exam","When","Status"],[["English Comprehension review","Available now","Score 8.00 / 10.00"],["Mathematics skills check","Closes Sun 15 Nov, 3:59 pm","Score 0.00 / 3.00"]]),"All exams")}<div style="height:16px"></div>
<div class="grid2">{sect("Report cards",tbl(["Term","Compiled","Status"],[["First Term","15 Nov 2026",badge("Payment required","warn")]],2),"All results")}{sect("Assignments",EMPTY("Nothing due","New assignments from your teachers appear here.","info"),"See all")}</div>{sect("New e-notes",EMPTY("No notes yet","Notes your teachers upload for your class appear here.","info"),"See all")}'''
def candidate_main():
    return f'''<div class="grid2"><section class="card"><h2>Admission offer</h2><p style="margin-bottom:12px">Pending · Respond by 22 Nov 2026</p><div class="actions" style="margin:0"><a class="btn" href="#">Accept offer</a><a class="btn alt" href="#">Decline offer</a></div></section>
<section class="card"><h2>Entrance exam</h2><p class="muted" style="margin-bottom:12px">Your entrance exams are taken at school.</p><a class="btn alt" href="#">See my exams</a></section></div>
<div class="grid2"><section class="card"><h2>Checklist</h2><ul class="list"><li><span>Birth certificate</span>{badge("Pending","warn")}</li></ul></section><section class="card"><h2>Invoices</h2><p class="muted">Any registration invoice will appear here once the Bursar issues it.</p></section></div>
{sect("Status history",'<ul class="list"><li><span>13 Nov 2026, 13:00</span>'+badge("Offer Extended","info")+'</li></ul>')}'''
ROLES={'admin':('Admin',[],'All sections · School overview',3),'head':('Principal',[],'Principal · Secondary School',2),'teacher':('Teacher',[],'Your teaching workspace',3),
'bursar':('Bursar',[],'Fees and payments · First Term · 2026/2027',2),'parent':('Parent',[],'Parent · Primary 4 A',2),'student':('Student',[],'Demo Student · Primary 4 A · First Term, 2026/2027',2),'candidate':('Candidate',[],'Demo Candidate · Offer Extended',1)}
NAMES={'admin':'Admin','head':'Demo Principal','teacher':'Demo Teacher','bursar':'Demo Bursar','parent':'Demo Parent','student':'Demo Student','candidate':'Demo Candidate'}
B={'admin':notice("1 submitted result waiting for approval","Primary 4 A · English Language"),'head':notice("1 submitted result waiting for approval","JSS 1 A · Mathematics"),'teacher':notice("1 result returned for correction","Chidinma Review Pupil · Mathematics")}
MAIN={'admin':admin_main,'head':head_main,'teacher':teacher_main,'bursar':bursar_main,'parent':parent_main,'student':student_main,'candidate':candidate_main}
def dash(role,empty=False,sfx=''):
    chip,_,sub,n=ROLES[role];main=(B.get(role,'') if not empty else '')+(MAIN[role](empty) if role in('head','teacher') else MAIN[role]())
    who=(f'{GREET}, {NAMES[role]}' if role!='candidate' else 'My admission')
    act='My Admission' if role=='candidate' else 'Dashboard'
    return shell(role,act,who,sub,[chip],main,n,TICK.get(role,TICK['admin']),'Dashboard',sfx)
def write(name,title,body,extra=''): open(OUT+name,'w').write(head_(title,extra)+body+foot_())
for r in ROLES: write(f'dashboard-{r}.html','Dashboard' if r!='candidate' else 'My admission',dash(r))
write('dashboard-head-empty.html','Dashboard',dash('head',True)); write('dashboard-teacher-empty.html','Dashboard',dash('teacher',True))
# combined role
def multi(kind,sfx=''):
    second='Head' if kind=='teacher-head' else 'Admin'
    smain=head_main() if kind=='teacher-head' else admin_main()
    sban=B['head'] if kind=='teacher-head' else B['admin']
    chips=['Teacher',second]
    tabs=f'<div class="tabs" role="tablist" aria-label="Dashboard sections"><button class="tabbtn" role="tab" id="t1{sfx}" aria-controls="b1{sfx}" aria-selected="true">My teaching</button><button class="tabbtn" role="tab" id="t2{sfx}" aria-controls="b2{sfx}" aria-selected="false" tabindex="-1">{second}</button></div>'
    main=tabs+f'<div class="blk on" id="b1{sfx}" role="tabpanel" aria-labelledby="t1{sfx}"><p class="blkhead">Teaching</p>{B["teacher"]}{teacher_main()}</div><div class="blk" id="b2{sfx}" role="tabpanel" aria-labelledby="t2{sfx}"><p class="blkhead">{second}</p>{sban}{smain}</div>'
    return shell(kind,'Dashboard',f'{GREET}, Demo Teacher','Teaching and '+second.lower()+' · '+('Primary School' if second=='Head' else 'All sections'),chips,main,4,TICK['teacher']+(TICK['head'] if second=='Head' else TICK['admin']),'Dashboard',sfx,N(kind))
write('dashboard-multi-role.html','Dashboard (Teacher and Head)',multi('teacher-head')); write('dashboard-multi-role-admin-teacher.html','Dashboard (Admin and Teacher)',multi('admin-teacher'))
# staff access
def staff(state=''):
    alert={'saved':f'<div class="alert ok" role="status">{ic("tick")}Role and Sections saved.</div>','error':f'<div class="alert bad" role="alert">{ic("alert")}Could not save. Choose at least one Section the person works in.</div>'}.get(state,'')
    err=' err' if state=='error' else ''
    works=''.join(f'<label class="chk"><input type="checkbox" name="works" value="{s}"{" checked" if (s=="Primary School" and state!="error") else ""}> {s}</label>' for s in['Early Years','Primary School','Secondary School'])
    headof=''.join(f'<label class="chk"><input type="checkbox" name="head" value="{s}"{" checked" if s=="Primary School" else ""}> {s}</label>' for s in['Early Years','Primary School','Secondary School'])
    roleopts=''.join(f'<option{" selected" if o=="Teacher" else ""}>{o}</option>' for o in['Teacher','Bursar','Admin'])
    main=f'''<p style="margin-bottom:12px"><a class="back" href="#">&larr; Staff</a></p>{alert}<div class="grid2" style="align-items:start">
<section class="card"><h2>Account</h2><p style="font:700 1.1rem var(--serif);margin-bottom:8px">Mrs Chinwe Obi</p><p class="sm" style="margin-bottom:12px">Sign-in: {badge("Active","ok")} {badge("Password set","info")}<br><span class="muted">Last sign-in: Fri 13 Nov 2026, 08:12</span></p>
<p class="xs muted" style="margin-bottom:4px">Roles</p><div class="chips" style="margin-bottom:12px">{badge("Teacher")}{badge("Head (from Primary)","role")}</div><p class="xs muted" style="margin-bottom:4px">Sections</p><div class="chips" style="margin-bottom:16px">{badge("Primary School","info")}</div><a class="btn alt" href="#">Open employment record</a></section>
<form class="card" method="post" action="#"><h2>Change role or Section</h2>
<label class="field"><span>Role</span><select class="inp" name="role">{roleopts}</select><p class="help">Only roles at or below your own are available. Head is not listed here: it is granted when someone is made Head of a Section.</p></label>
<fieldset class="field{err}"><legend>Works in</legend>{works}{'<p class="help" style="color:var(--bad);font-weight:700">Choose at least one Section.</p>' if state=="error" else ''}</fieldset>
<fieldset class="field"><legend>Head of</legend>{headof}<p class="help">Only people who can assign Heads see this group.</p></fieldset>
<button class="btn" type="submit">Save role and Section</button></form></div>'''
    return shell('admin','Staff access','Staff access','Mrs Chinwe Obi · Teacher',['Admin'],main,3,TICK['admin'],'Staff access')
write('staff-access.html','Staff access',staff()); write('staff-access-saved.html','Staff access',staff('saved')); write('staff-access-error.html','Staff access',staff('error'))
# shell preview
def shellpage():
    pick='<form class="pickf" aria-label="Preview a role"><b>Preview:</b>'
    blocks='';css=''
    opts=[('admin','Admin'),('head','Head'),('teacher','Teacher'),('bursar','Bursar'),('parent','Parent'),('student','Student'),('candidate','Candidate'),('teacher-head','Teacher + Head'),('admin-teacher','Admin + Teacher'),('long','Long page')]
    for k,(r,l) in enumerate(opts):
        pick+=f'<input class="sr" type="radio" name="role" id="r-{r}"{" checked" if k==0 else ""}><label class="pk" for="r-{r}">{l}</label>'
        css+=f'#r-{r}:checked~.stage .blk-{r}{{display:block}}#r-{r}:checked~.pickf label[for=r-{r}]{{background:#0E4A47;color:#fff}}#r-{r}:focus-visible~.pickf label[for=r-{r}]{{outline:3px solid #1C2B4D}}'
    pick+=''
    # build inputs outside form for sibling selectors
    inputs=''.join(f'<input class="sr" type="radio" name="role" id="r-{r}"{" checked" if k==0 else ""}>' for k,(r,l) in enumerate(opts))
    labels=''.join(f'<label class="pk" for="r-{r}">{l}</label>' for r,l in opts)
    css=''.join(f'#r-{r}:checked~.stage .blk-{r}{{display:block}}#r-{r}:checked~.pickf label[for=r-{r}]{{background:#0E4A47;color:#fff}}#r-{r}:focus-visible~.pickf label[for=r-{r}]{{outline:3px solid #1C2B4D}}' for r,l in opts)
    long=tbl(["Name","Role","Section","Status"],[[n,r,s,badge("Active","ok")] for n,r,s in [("Mrs Chinwe Obi","Teacher","Primary School"),("Mr Emeka Nwosu","Teacher","Secondary School"),("Mrs Adaeze Okafor","Bursar","All sections"),("Mr Ifeanyi Eze","Teacher","Primary School"),("Miss Ngozi Ibe","Teacher","Secondary School"),("Mrs Blessing Ugwu","Teacher","Primary School"),("Mr Chukwudi Ani","Teacher","Secondary School"),("Mrs Ujunwa Agu","Teacher","Primary School"),("Mr Obinna Nnaji","Teacher","Secondary School"),("Mrs Amaka Eze","Teacher","Primary School"),("Mr Kelechi Mba","Teacher","Secondary School"),("Miss Chioma Okeke","Teacher","Primary School"),("Mr Tochukwu Aneke","Teacher","Secondary School"),("Mrs Nkechi Onu","Teacher","Primary School"),("Mr Ikenna Okoro","Teacher","Secondary School"),("Mrs Ebere Chukwu","Teacher","Primary School"),("Mr Uche Ezeh","Teacher","Secondary School"),("Miss Ada Nweke","Teacher","Primary School")]])
    for r,l in opts:
        if r=='long': body=shell('admin','Staff HR','Staff HR','All sections · 18 staff',['Admin'],'<section class="card">'+long+'</section>',3,TICK['admin'],'Staff',f'-{r}')
        elif r=='teacher-head': body=multi('teacher-head','-teacher-head')
        elif r=='admin-teacher': body=multi('admin-teacher','-admin-teacher')
        else: body=dash(r,False,f'-{r}')
        body=re.sub(r'<svg width="0".*?</svg>','',body,count=0,flags=re.S) if False else body
        blocks+=f'<div class="blk-{r} pv">{body}</div>'
    # multi variants share ids with sfx '' : give unique suffixes
    return f'''<style>.pickf{{display:flex;gap:6px;flex-wrap:wrap;align-items:center;padding:8px 12px;background:#fff;border-bottom:1px solid #E2D9BF;position:sticky;top:0;z-index:100}}.pk{{display:inline-flex;align-items:center;min-height:44px;padding:0 14px;border-radius:999px;border:2px solid #0E4A47;font-weight:700;color:#0E4A47}}@media(hover:hover){{.pk:hover{{background:#DCEBE8}}}}.pv{{display:none}}{css}.pv .ticker{{position:static}}.pv .side{{top:0;height:100vh}}
#mshow:checked~.stage .more{{display:block;position:fixed;inset:0;z-index:90;background:rgba(10,56,54,.55)}}@media(min-width:768px){{#mshow:checked~.stage .more{{display:none}}}}</style>{inputs}<input class="sr" type="checkbox" id="mshow"><form class="pickf" aria-label="Preview a role"><b>Preview:</b>{labels}<label class="pk" for="mshow" style="border-style:dashed">Phone: show More sheet</label></form><div class="stage">{blocks}</div>'''
sp=shellpage()
# ensure unique ids for multi-role blocks inside the shell preview
write('shell.html','Shell preview',sp)
# auth
SB=f'<div class="brandpane" style="background-image:url({PHOTO})"><img class="lockup" src="{FULL}" alt="{SCHOOL}. Building Beacons of Greatness" width="378" height="320"><div class="strip"><img src="{MARK}" alt="" width="44" height="44"><span>{SCHOOL}</span></div></div>'
def auth(title,inner): return head_(title)+f'<div class="auth">{SB}<main class="formpane" id="main"><div class="box">{inner}</div></main></div>'+foot_()
def signin(state=''):
    al={'error':f'<div class="alert bad" role="alert">{ic("alert")}The details you entered do not match. Check them and try again.</div>','throttled':f'<div class="alert warn" role="alert">{ic("clock")}Too many attempts. Please wait a minute and try again.</div>'}.get(state,'')
    inv=' aria-invalid="true"' if state=='error' else ''
    btn={'loading':f'<button class="btn" type="submit" style="width:100%" disabled aria-live="polite"><span class="spin" aria-hidden="true"></span> Signing in</button>','throttled':'<button class="btn" type="submit" style="width:100%" disabled>Sign in</button>'}.get(state,'<button class="btn" type="submit" style="width:100%">Sign in</button>')
    return auth('Sign in',f'''<h1>Sign in</h1><p>Use the email or username and password the school gave you.</p>{al}<form method="post" action="#" data-load>
<label class="field{" err" if state=="error" else ""}"><span>Email or username</span><input class="inp" name="login" autocomplete="username" autocapitalize="none" required{inv}></label>
<label class="field{" err" if state=="error" else ""}"><span>Password</span><span class="pw"><input class="inp" type="password" name="password" autocomplete="current-password" required{inv}><button class="eye" type="button" aria-label="Show password" aria-pressed="false">{ic("eye")}</button></span></label>
<label class="chk" style="border:0;padding:0;margin-bottom:16px"><input type="checkbox" name="remember"> Keep me signed in on this device</label>
{btn}</form><div class="links"><a href="forgot-password.html">Forgot password?</a><a href="#">&larr; Back to the school website</a></div>''').replace(f'<div class="row"><a href="forgot-password.html">Forgot password?</a></div>','<div class="row"><a href="forgot-password.html">Forgot password?</a></div>')
write_raw=lambda n,h: open(OUT+n,'w').write(h)
write_raw('signin.html',signin());write_raw('signin-error.html',signin('error'));write_raw('signin-throttled.html',signin('throttled'));write_raw('signin-loading.html',signin('loading'))
write_raw('forgot-password.html',auth('Forgot password',f'''<h1>Forgot your password?</h1><p>Enter your email or username. If the details match an account, we will send a reset link.</p><form method="post" action="forgot-confirmation.html"><label class="field"><span>Email or username</span><input class="inp" name="login" autocomplete="username" autocapitalize="none" required></label><button class="btn" type="submit" style="width:100%">Send reset link</button></form><div class="links"><a href="signin.html">&larr; Back to sign in</a></div>'''))
write_raw('forgot-confirmation.html',auth('Check your email',f'''<h1>Check your email</h1><p>If the details match an account, we will send a reset link.</p><a class="btn" href="signin.html" style="width:100%">Back to sign in</a>'''))


# ---------- list + detail pattern ----------
def listpage(cfg):
    chips=''.join(f'<a class="chip" href="?status={k}" data-k="{k}">{l} <span class="n">{n}</span></a>' for k,l,n in cfg['chips'])
    sel=''.join(f'<label class="sr" for="{f["n"]}">{f["l"]}</label><select class="inp" id="{f["n"]}" name="{f["n"]}"><option value="">{f["l"]}: all</option>'+''.join(f'<option>{o}</option>' for o in f['o'])+'</select>' for f in cfg['filters'])
    rows=''.join(f'<tr data-status="{r[0]}" data-f1="{r[1]}" data-f2="{r[2]}" data-name="{r[3].lower()}"><td class="name" data-l=""><a href="{cfg["detail"]}">{r[3]}</a><span class="sub">{r[4]}</span></td><td data-l="{cfg["cols"][0]}">{r[1]}</td><td data-l="{cfg["cols"][1]}">{r[2]}</td><td data-l="Status">{badge(r[5],r[6])}</td><td class="vw r" data-l=""><a class="btn alt" style="min-height:44px" href="{cfg["detail"]}" aria-label="View {r[3]}">View</a></td></tr>' for r in cfg['rows'])
    head=f'<thead><tr><th>{cfg["name"]}</th><th>{cfg["cols"][0]}</th><th>{cfg["cols"][1]}</th><th>Status</th><th></th></tr></thead>'
    first=cfg['chips'][0]
    js=f"""(function(){{var p=new URLSearchParams(location.search),C={first[2] if False else 0};
var st=p.get('status')||'{cfg['default']}',q=(p.get('q')||'').toLowerCase(),f1=p.get('{cfg['filters'][0]['n']}')||'',f2=p.get('{cfg['filters'][1]['n']}')||'',tot={{{','.join(f"'{k}':{n}" for k,l,n in cfg['chips'])}}};
var w=document.getElementById('list'),rows=[].slice.call(w.querySelectorAll('tbody tr')),n=0;
[].forEach.call(document.querySelectorAll('.chip'),function(c){{c.setAttribute('aria-current',c.dataset.k===st)}});
document.querySelector('[name=q]').value=p.get('q')||'';var s1=document.getElementById('{cfg['filters'][0]['n']}'),s2=document.getElementById('{cfg['filters'][1]['n']}');s1.value=f1;s2.value=f2;
rows.forEach(function(r){{var ok=(st==='all'||r.dataset.status===st)&&(!f1||r.dataset.f1===f1)&&(!f2||r.dataset.f2.indexOf(f2)>-1)&&(!q||r.dataset.name.indexOf(q)>-1);r.hidden=!ok;if(ok)n++}});
var only=!f1&&!f2&&!q,N=only?tot[st]:n;document.getElementById('res').textContent=n?'Showing '+n+' of '+N:'Showing 0 results';
var s=p.get('state');w.classList.remove('state-loading','state-empty');var cl=s==='loading'?'state-loading':(s==='empty'||!n?'state-empty':'');if(cl)w.classList.add(cl);
if(!only||st==='x'){{document.querySelector('.pager').style.display='none'}}}})();"""
    return shell('admin',cfg['active'],cfg['title'],cfg['sub'],['Admin'],f'''<div class="pagehead"><div></div><a class="btn" href="#">{ic("plus")}{cfg["add"]}</a></div>
<section class="filters" aria-label="Filters"><form method="get" action=""><div class="chiprow" role="group" aria-label="Status">{chips}</div>
<div class="fbar"><label class="srch"><span class="sr">Search by name</span>{ic("search")}<input class="inp" type="search" name="q" placeholder="Search by name"></label>
<a class="btn alt filtbtn" href="#filters">{ic("filter")}Filters</a>
<div class="fsheet" id="filters"><div class="sheet"><div class="sheet-h"><span>Filters</span><a href="#top">{ic("x")}Close</a></div><div class="fsel">{sel}</div><div class="sheet-a"><button class="btn" type="submit">Apply</button><a class="btn alt" href="?">Clear</a></div></div></div>
<button class="btn alt inl" type="submit">Search</button><a class="clear inl" href="?">Clear filters</a></div></form><p class="resline" id="res" aria-live="polite">Showing {cfg['n']} of {cfg['chips'][0][2]}</p></section>
<div class="rows" id="list"><table class="tbl">{head}<tbody>{rows}</tbody></table><div class="skel" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
<div class="noresult" role="status"><b>Nothing matches these filters.</b><a class="btn alt" href="?">Clear filters</a></div></div>
<nav class="pager" aria-label="Pages"><a href="#" aria-disabled="true">Previous</a><a href="#" aria-current="page">1</a><a href="#">2</a><a href="#">3</a><span>&hellip;</span><a href="#">13</a><a href="#">Next</a></nav><script>{js}</script>''',3,TICK['admin'],cfg['title'])
STAFF=dict(active='Staff HR',title='Staff HR',sub='All sections · Staff records',add='Create staff account',detail='detail-page.html',name='Name',cols=['Role','Section'],default='active',n=9,
 chips=[('active','Active',98),('exited','Exited',31),('disabled','Disabled',5)],filters=[dict(n='role',l='Role',o=['Teacher','Bursar','Admin','Head']),dict(n='section',l='Section',o=['Early Years','Primary School','Secondary School'])],
 rows=[('active','Teacher','Primary School','Mrs Chinwe Obi','Last sign-in Fri 13 Nov','Active','ok'),('active','Teacher','Secondary School','Mr Emeka Nwosu','Last sign-in Sat 14 Nov','Active','ok'),('active','Bursar','Primary School','Mrs Adaeze Okafor','Last sign-in Sun 15 Nov','Active','ok'),('active','Head','Secondary School','Mr Ifeanyi Eze','Last sign-in Sun 15 Nov','Active','ok'),('active','Teacher','Primary School','Miss Ngozi Ibe','Last sign-in Thu 12 Nov','Active','ok'),('active','Teacher','Secondary School','Mr Chukwudi Ani','Last sign-in Fri 13 Nov','Active','ok'),('active','Admin','Primary School','Mrs Blessing Ugwu','Last sign-in Sun 15 Nov','Active','ok'),('active','Teacher','Primary School','Mrs Ujunwa Agu','Last sign-in Wed 11 Nov','Active','ok'),('active','Teacher','Secondary School','Mr Obinna Nnaji','Last sign-in Fri 13 Nov','Active','ok'),
 ('exited','Teacher','Primary School','Mrs Amaka Eze','Left 31 Jul 2026','Exited',''),('exited','Teacher','Secondary School','Mr Kelechi Mba','Left 31 Jul 2026','Exited',''),('disabled','Teacher','Primary School','Miss Chioma Okeke','Sign-in disabled 2 Nov','Disabled','bad')])
APPS=dict(active='Applications',title='Applications',sub='All sections · Admissions',add='New application',detail='detail-page-application.html',name='Applicant',cols=['Level','Class'],default='all',n=8,
 chips=[('all','All',212),('paid','Paid',140),('unpaid','Unpaid',38),('awaiting','Awaiting date',24),('expired','Expired',10)],filters=[dict(n='level',l='Level',o=['Early Years','Primary','Secondary']),dict(n='class',l='Class',o=['Nursery 1','Primary 1','Primary 3','JSS 1','SS1'])],
 rows=[('paid','Primary','Primary 3','Chinedu Okonkwo','Parent: Mrs Ngozi Okonkwo','Paid','ok'),('unpaid','Secondary','JSS 1','Amara Eze','Parent: Mr Emeka Eze','Unpaid','warn'),('awaiting','Early Years','Nursery 1','Somtochukwu Obi','Parent: Mrs Ada Obi','Awaiting date','info'),('paid','Secondary','SS1','Kamsiyochi Nwosu','Parent: Mr Ifeanyi Nwosu','Paid','ok'),('expired','Primary','Primary 1','Ifunanya Agu','Parent: Mrs Ujunwa Agu','Expired','bad'),('paid','Primary','Primary 1','Tobenna Ani','Parent: Mr Chukwudi Ani','Paid','ok'),('unpaid','Early Years','Nursery 1','Zainab Bello','Parent: Mrs Fatima Bello','Unpaid','warn'),('awaiting','Secondary','JSS 1','Obiora Mba','Parent: Mrs Kelechi Mba','Awaiting date','info')])
# applications rows need an Applied column value in place of section: reuse f2 as class, show date in col 2
for r in []: pass
open(OUT+'list-page.html','w').write(head_('Staff HR')+listpage(STAFF)+foot_())
open(OUT+'list-page-applications.html','w').write(head_('Applications')+listpage(APPS)+foot_())
def detail(cfg):
    sm=''.join(f'<div><dt>{a}</dt><dd>{b}</dd></div>' for a,b in cfg['sum'])
    sec=''.join(f'<section class="card" style="margin-top:16px"><h2>{t}</h2>{c}</section>' for t,c in cfg['rel'])
    sec2=cfg['sec']
    return shell('admin',cfg['active'],cfg['name'],cfg['sub'],['Admin'],f'''<a class="crumb" href="{cfg['back']}">&larr; Back to {cfg['list']}</a>
<div class="chips" style="margin-bottom:16px">{cfg['badges']}</div>
<section class="card"><h2>Summary</h2><dl class="summary">{sm}</dl></section>
<section class="card" style="margin-top:16px"><h2>Actions</h2><div class="agroup"><a class="btn" href="{cfg['pri'][1]}">{cfg['pri'][0]}</a>{''.join(f'<a class="btn alt" href="#">{t}</a>' for t in cfg['sec'])}</div>
<div class="danger-zone"><h3>Careful</h3><a class="btn danger" href="#confirm">{cfg['danger'][0]}</a><div class="confirm" id="confirm" role="alertdialog" aria-labelledby="cq"><p id="cq">{cfg['danger'][1]}</p><div class="agroup"><button class="btn danger" type="button">{cfg['danger'][0]}</button><a class="btn alt" href="#top">Cancel</a></div></div></div></section>{sec}''',3,TICK['admin'],cfg['name'])
D1=dict(active='Staff HR',name='Mrs Chinwe Obi',sub='Teacher · Primary School',back='list-page.html?status=active&role=Teacher',list='Staff',badges=badge('Active','ok')+badge('Teacher')+badge('Head (from Primary)','role'),
 sum=[('Role','Teacher, Head (from Primary)'),('Sections','Primary School'),('Sign-in','Active, password set'),('Last sign-in','Fri 13 Nov 2026, 08:12')],pri=('Staff access','staff-access.html'),sec=['Reset password','Open employment record'],
 danger=('Disable sign-in','Disable sign-in for Mrs Chinwe Obi? She will not be able to sign in until you enable it again.'),
 rel=[('Teaching',tbl(['Class','Subject'],[['Primary 4 A','English Language'],['Primary 4 A','Mathematics']])),('Recent activity',tbl(['When','What'],[['Fri 13 Nov, 08:12','Signed in'],['Thu 12 Nov, 14:30','Submitted English Language results for Primary 4 A']]))])
D2=dict(active='Applications',name='Chinedu Okonkwo',sub='Application for Primary · Primary 3',back='list-page-applications.html?status=paid',list='Applications',badges=badge('Paid','ok')+badge('Awaiting date','info'),
 sum=[('Parent','Mrs Ngozi Okonkwo'),('Phone','0803 000 0000'),('Applied','14 Nov 2026, 10:42'),('Application fee','₦1,250.50, Paystack'),('Receipt','RCT-2026-000123')],pri=('Assign session','#'),sec=['Mark paid','Resend confirmation'],
 danger=('Delete application','Delete this application? This cannot be undone.'),rel=[('Payment',tbl(['Reference','Date','Amount'],[['OKF-APP-7H3K9Q2X','14 Nov 2026','₦1,250.50']],2)),('History',tbl(['When','What'],[['14 Nov 2026, 10:42','Application received'],['14 Nov 2026, 10:44','Payment confirmed']]))])
open(OUT+'detail-page.html','w').write(head_('Staff record')+detail(D1)+foot_()); open(OUT+'detail-page-application.html','w').write(head_('Application')+detail(D2)+foot_())
print(sorted(os.listdir(OUT)))
