import sys,io,contextlib,copy
sys.path.insert(0,'/home/claude/a')
with contextlib.redirect_stdout(io.StringIO()):
    import gen2 as H
G=H.G;ic=G.ic;B=G.badge;M=H.M;fld=H.fld;sw=H.sw;form=H.form;lst=H.lst;rec=H.rec;CLASSES=H.CLASSES;ADMIT=H.ADMIT
H.OUT='/home/claude/a/docs/design/app/wave2b1/'
CSS='href="../wave1/app.css"><link rel="stylesheet" href="../wave2a/wave2a.css"><link rel="stylesheet" href="wave2b1.css">'
H.head2=lambda t:G.head_(t).replace('href="app.css">',CSS)
H.foot2=lambda js='':G.foot_().replace('src="app.js"','src="../wave1/app.js"').replace('</body>',js+'</body>')
R={'r':'admin'};CHIP={'admin':'Admin','head':'Head','teacher':'Teacher','bursar':'Bursar'}
L3={'Results':'../wave2b1/results-review.html','Result configuration':'../wave2b1/result-configuration.html','CBT':'../wave2b1/cbt-exams.html','CBT results':'../wave2b1/cbt-results.html','Fee schedule':'../wave2b1/fee-schedule.html','Payments':'../wave2a/payments.html','Invoices':'../wave2a/invoices.html','Receipts':'../wave2a/receipts.html','Parents':'../wave2a/parents.html','Staff':'../wave2a/staff-list-variant.html'}
def fx(h): return h if h=='#' or h.startswith('..') else '../wave2a/'+h
def nav3():
    role=R['r']
    if role=='admin':
        sp=[('d','Dashboard','home','../wave1/dashboard-admin.html')]
        for e in copy.deepcopy(G.ADM): sp.append((e[0],e[1],e[2],[(l,i,fx(H.HREF.get(l,h))) for l,i,h in e[3]]))
        return sp
    sp=[]
    for e in G.N(role):
        if e[0]=='d': sp.append((e[0],e[1],e[2],'../wave1/'+e[3] if e[3]!='#' else L3.get(e[1],'#')))
        else: sp.append((e[0],e[1],e[2],[(l,i,L3.get(l,'#') if h=='#' else '../wave1/'+h) for l,i,h in e[3]]))
    return sp
def shell3(active,title,sub,main):
    r=R['r'];return G.shell(r,active,title,sub,[CHIP[r]],main,3,G.TICK[r],title,'',nav3())
H.shell=shell3
def pg(file,title,sub,active,main,js='',role='admin'):
    R['r']=role;H.page(file,title,shell3(active,title,sub,main),js)
def btn(l,h,c='alt',x=''): return f'<a class="btn {c}" href="{h}"{x}>{l}</a>'
def off(l): return f'<a class="btn" aria-disabled="true" href="#" tabindex="-1">{l}</a>'
def confirm(i,t,b,danger=False): return f'<div class="confirm{"" if danger else " neutral"}" id="{i}" role="alertdialog" aria-labelledby="{i}q"><p id="{i}q">{t}</p><div class="agroup"><button class="btn{" danger" if danger else ""}" type="button">{b}</button><a class="btn alt" href="#top">Cancel</a></div></div>'
def card(t,h,head=''): return f'<section class="card" style="margin-bottom:16px">'+(f'<div class="cardhead"><h2>{t}</h2>{head}</div>' if head else f'<h2>{t}</h2>')+f'{h}</section>'
def crumb(h,l): return f'<a class="crumb" href="{h}">&larr; Back to {l}</a>'
def dl(p): return '<dl class="summary">'+''.join(f'<div><dt>{a}</dt><dd>{b}</dd></div>' for a,b in p)+'</dl>'
def mt(cols,rows,num=()):
    act=any(isinstance(r,tuple) for r in rows)
    th=''.join(f'<th class="{"num" if i in num else ""}">{c}</th>' for i,c in enumerate(cols))+('<th></th>' if act else '')
    b=''
    for r in rows:
        cs,a=(r if isinstance(r,tuple) else (r,''))
        b+='<tr>'+''.join(f'<td class="{"name " if i==0 else ""}{"num" if i in num else ""}" data-l="{"" if i==0 else cols[i]}">{c}</td>' for i,c in enumerate(cs))+(f'<td class="vw r" data-l=""><div class="rowbtns">{a}</div></td>' if act else '')+'</tr>'
    return f'<div class="rows"><table class="tbl"><thead><tr>{th}</tr></thead><tbody>{b}</tbody></table></div>'
def rb(l,h='#',aria=''): return f'<a class="btn alt" style="min-height:44px" href="{h}" aria-label="{l} {aria}">{l}</a>'
# ================= A. FEES =================
T1='First Term 2026/2027'
# 1 Record payment, step 1
RP=[('Chinedu Okonkwo','Primary 4 A','INV-2026-0142','Tuition',45000,'Unpaid','warn'),('Somtochukwu Eze','Primary 5 B','INV-2026-0192','Tuition',90000,'Part paid','info'),('Zainab Bello','SS 1 A','INV-2026-0211','Tuition',275000,'Unpaid','warn'),('Ugochukwu Madu (applicant)','','INV-2026-0215','Application fee',1250,'Unpaid','warn'),('Hauwa Bello','Nursery 2 A','INV-2026-0233','Tuition',60000,'Part paid','info'),('Obiora Mba','Primary 6 A','INV-2026-0240','Uniform',18500,'Unpaid','warn')]
lst(dict(file='record-payment.html',title='Record payment',sub='All sections · Fees',active='Payments',detail='record-payment-form.html',search='Search by name or username',total=48,chips=[],default='all',
 intro='<p class="step"><b>Step 1 of 2.</b> Choose the invoice this payment is for. Only unpaid and part paid invoices are listed.</p>',
 cols=['Pupil or applicant','Invoice','Type','Balance','Status'],num=[3],rows=[dict(name=n,sub=c,q=n+' '+i,cells=[i,t,M(b),B(s,k)],aria=n+', '+i) for n,c,i,t,b,s,k in RP]))
# 2 Record payment, step 2
def rpform(st=''):
    er=st=='errors'
    pre=card('Invoice',dl([('Pupil','Somtochukwu Eze · Primary 5 B'),('Invoice','INV-2026-0192'),('Type','Tuition'),('Term',T1),('Invoice amount',M(190000)),('Paid so far',M(100000)),('Balance',M(90000))]))
    sets=[('Payment','',[fld('Amount (₦)','amount',v='95,000' if er else '90,000',hint='The balance is ₦90,000. A part payment is fine.',err='The amount is more than the balance of ₦90,000.' if er else ''),fld('Method','method',opts=['Cash','Bank transfer','POS'],v='Bank transfer'),fld('Reference or teller number','ref',v='',err='Enter the teller number for a bank transfer.' if er else '',hint='Optional for cash.'),fld('Date paid','date','date',v='2026-11-16'),fld('Note','note','area',req=False,full=True)])]
    form(dict(file={'':'record-payment-form.html','errors':'record-payment-form-errors.html','saved':'record-payment-form-saved.html'}[st],title='Record payment',sub='Step 2 of 2 · INV-2026-0192',active='Payments',back='record-payment.html',list='Record payment',pre=pre,state=st,
     saved='Payment recorded. It is waiting for approval: the invoice still shows ₦90,000 owing and no receipt is issued until an approver accepts it. <a href="../wave2a/payments.html?status=awaiting">See Awaiting approval</a>',errors=[('amount','The amount is more than the balance of ₦90,000.'),('ref','Enter the teller number for a bank transfer.')],sets=sets))
for s in('','errors','saved'): rpform(s)
# 3 Generate invoices
def gen(st=''):
    n={'':(118,14,6),'none':(0,132,0),'done':(118,14,6)}[st]
    sel=''.join(fld(l,i,opts=o,v=v) for l,i,o,v in[('Term','term',[T1,'Second Term 2025/2026'],T1),('Section','section',['Early Years','Primary School','Secondary School'],'Primary School'),('Level','level',['All Levels','Nursery','Lower Primary','Upper Primary'],'All Levels')])
    ch=card('Choose who to invoice',f'<form method="get" action="#"><div class="fgrid">{sel}</div><div class="formfoot"><button class="btn alt" type="submit">Show preview</button></div></form>')
    if st=='done':
        main=crumb('../wave2a/invoices.html','Invoices')+f'<div class="alert ok" role="status">{ic("tick")}118 invoices generated for {T1}, Primary School.</div>'+f'<div class="counts"><div class="count"><b>118</b><span>Generated</span></div><div class="count"><b>14</b><span>Already invoiced</span></div><div class="count"><b>6</b><span>Skipped</span></div></div><div class="agroup">{btn("View invoices","../wave2a/invoices.html","")}{btn("See pupils not invoiced","../wave2a/invoices.html?status=notinv")}</div>'
    else:
        c=f'<div class="counts"><div class="count"><b>{n[0]}</b><span>Will be invoiced</span></div><div class="count"><b>{n[1]}</b><span>Already invoiced</span></div><div class="count"><b>{n[2]}</b><span>Skipped</span></div></div>'
        if st=='none': c+='<p>Everyone in this selection already has an invoice for this term, so there is nothing to generate.</p><div class="agroup">'+off('Generate 0 invoices')+'</div>'
        else: c+='<h3>Why 6 were skipped</h3><ul class="reasons"><li>4 pupils have no fee in the Fee schedule for their class.</li><li>2 pupils are not placed in a class.</li></ul><div class="agroup">'+btn('Generate 118 invoices','#k0','')+btn('Open the Fee schedule','fee-schedule.html')+'</div>'+confirm('k0',f'Generate 118 invoices for {T1}, Primary School, all Levels? Pupils who already have an invoice are skipped.','Generate 118 invoices')
        main=crumb('../wave2a/invoices.html','Invoices')+ch+card('Preview',c)
    pg({'':'generate-invoices.html','none':'generate-invoices-none.html','done':'generate-invoices-done.html'}[st],'Generate invoices','All sections · Fees','Invoices',main)
for s in('','none','done'): gen(s)
# 4 Fee schedule
IT=[('Tuition',9),('Development levy',6),('Textbooks',6),('Uniform',3),('Application fee',1)]
SL=[(T1,'Tuition','Level: Nursery',60000),(T1,'Tuition','Class: Primary 4',45000),(T1,'Tuition','Department: Science (SS 1 to SS 2)',190000),(T1,'Development levy','Level: Upper Primary',25000),(T1,'Textbooks','Class: Primary 4',15000)]
fs=f'<div class="segs"><label for="fterm" style="font-weight:700">Term</label><form method="get" action="#" class="inline-add"><select class="inp" id="fterm" name="term" style="min-width:240px"><option>{T1}</option><option>Second Term 2025/2026</option></select><button class="btn alt" type="submit">Show</button></form></div>'
items=mt(['Fee item','Used in'],[([n,f'{u} lines'],rb('Rename','fee-item-form.html?rename',n)) for n,u in IT])
lines=mt(['Term','Item','Scope','Amount'],[([t,i,s,M(a)],rb('Edit','fee-line-form.html?edit',i+', '+s)+'<a class="btn danger" style="min-height:44px" href="#rm" aria-label="Remove '+i+', '+s+'">Remove</a>') for t,i,s,a in SL],num=[3])
pg('fee-schedule.html','Fee schedule','All sections · Fees','Fee schedule',fs+card('Fee items',items,btn('Add fee item','fee-item-form.html','alt'))+card('Schedule lines',lines+confirm('rm','Remove Textbooks for Class: Primary 4 from First Term 2026/2027? Invoices already generated keep their amounts.','Remove line',True),btn('Add schedule line','fee-line-form.html','','')))
form(dict(file='fee-item-form.html',title='Fee item',sub='Fee schedule',active='Fee schedule',back='fee-schedule.html',list='Fee schedule',sets=[('Fee item','Rename keeps the item in every schedule line that uses it.',[fld('Name','name',v='Development levy',full=True)])]))
form(dict(file='fee-line-form.html',title='Schedule line',sub='Fee schedule',active='Fee schedule',back='fee-schedule.html',list='Fee schedule',sets=[('Schedule line','',[fld('Term','term',opts=[T1,'Second Term 2025/2026'],v=T1),fld('Fee item','item',opts=[n for n,u in IT],v='Tuition'),fld('Applies to','scope',opts=['Level','Class','Department'],v='Class'),H.fgroups('Class','class',ADMIT,'Primary 4'),fld('Amount (₦)','amt',v='45,000')])]))
# 5 Payment gateway
CB='https://oakfield.example.edu.ng/payments/paystack/callback';WH='https://oakfield.example.edu.ng/payments/paystack/webhook'
def secret(l,i,locked):
    r='' if locked else f'<details class="replace"><summary class="btn alt">Replace</summary><div class="inner"><label class="sr" for="{i}-n">New {l}</label><input class="inp" id="{i}-n" type="password" autocomplete="off" placeholder="Paste the new key"><button class="btn" type="button">Save key</button></div></details>'
    return f'<div class="field"><b style="display:block;margin-bottom:6px">{l}</b><div class="secret"><span class="dots" role="img" aria-label="{l} is set and hidden">••••••••••••••••••••</span>'+B('Set','ok')+f'</div>{r}</div>'
def cp(l,v,i): return f'<div class="field"><label for="{i}" style="font-weight:700;display:block;margin-bottom:6px">{l}</label><div class="copyrow"><input class="inp" id="{i}" readonly value="{v}"><button class="btn alt" type="button" data-copy="{i}" aria-label="Copy {l}">Copy</button></div></div>'
CJS="<script>document.addEventListener('click',function(e){var b=e.target.closest('[data-copy]');if(!b)return;var i=document.getElementById(b.dataset.copy);try{navigator.clipboard.writeText(i.value)}catch(x){i.select()}b.textContent='Copied';setTimeout(function(){b.textContent='Copy'},1800)})</script>"
def gw(st=''):
    lk=st=='locked';role='bursar' if lk else 'admin'
    stt={'':B('Connected','ok'),'ok':B('Connected','ok'),'failed':B('Not connected','bad'),'locked':B('Connected','ok')}[st]
    al={'ok':f'<div class="alert ok" role="status">{ic("tick")}Connection works. Paystack accepted the saved keys.</div>','failed':'<div class="alert bad" role="alert">Paystack did not accept the saved keys. Replace the secret key and test again.</div>'}.get(st,'')
    lock='<div class="locknote">'+ic('lock')+'Only an Admin can change this. You can read the settings and copy the addresses.</div>' if lk else ''
    test='' if lk else '<div class="agroup" style="margin-top:16px">'+btn('Test connection','payment-gateway-test-ok.html','')+'</div>'
    main=lock+al+card('Paystack',f'<p style="margin-top:0">Status: {stt}</p>'+secret('Public key','pk',lk)+secret('Secret key','sk',lk))+card('Addresses to paste into Paystack','<p class="step" style="margin-top:0">Add both in the Paystack dashboard under Settings, API keys and webhooks.</p>'+cp('Callback address',CB,'cb')+cp('Webhook address',WH,'wh')+test)
    pg({'':'payment-gateway.html','ok':'payment-gateway-test-ok.html','failed':'payment-gateway-test-failed.html','locked':'payment-gateway-locked.html'}[st],'Payment gateway','All sections · Fees','Payments' if lk else 'Payment gateway',main,CJS,role)
for s in('','ok','failed','locked'): gw(s)
# 6 Expense form
def ex(st='',edit=False):
    er=st=='errors'
    sets=[('Expense','',[fld('Date','date','date',v='' if er else '2026-11-12'),fld('Payee','payee',v='' if er else 'Eze Stationers',err='Enter who was paid.' if er else ''),fld('Description','desc',v='Exam stationery',full=True),fld('Amount (₦)','amt',v='' if er else '38,000',err='Enter the amount.' if er else '')])]
    f='expense-form-edit.html' if edit else {'':'expense-form.html','errors':'expense-form-errors.html','saved':'expense-form-saved.html'}[st]
    form(dict(file=f,title='Edit expense' if edit else 'Add expense',sub='Payments · Expenses',active='Payments',back='../wave2a/payments.html?status=expense',list='Payments',state=st,saved='Expense saved. It now shows under Expenses on Payments.',errors=[('payee','Enter who was paid.'),('amt','Enter the amount.')],sets=sets))
for s in('','errors','saved'): ex(s)
ex('',True)
# ================= B. RESULTS =================
def tabs(a): return '<nav class="tabs" aria-label="Results views"><a href="results-review.html"'+(' aria-current="page"' if a==0 else '')+'>Result review</a><a href="report-cards.html"'+(' aria-current="page"' if a==1 else '')+'>Report cards</a></nav>'
RV=[('Chinedu Okonkwo','English','Primary 4 A','Submitted','info','submitted','Primary School','Primary 4','14 Nov 2026'),('Amara Eze','English','Primary 4 A','Submitted','info','submitted','Primary School','Primary 4','14 Nov 2026'),('Somtochukwu Obi','Mathematics','Primary 5 B','Returned','warn','returned','Primary School','Primary 5','12 Nov 2026'),('Kamsiyochi Nwosu','Basic Science','JSS 1 A','Submitted','info','submitted','Secondary School','JSS 1','13 Nov 2026'),('Zainab Bello','Chemistry','SS 1 A','Approved','ok','approved','Secondary School','SS 1','10 Nov 2026'),('Hauwa Bello','Numeracy','Nursery 2 A','Approved','ok','approved','Early Years','Nursery 2','9 Nov 2026'),('Tobenna Ani','English','JSS 2 B','Submitted','info','submitted','Secondary School','JSS 2','14 Nov 2026')]
lst(dict(file='results-review.html',title='Results',sub='All sections · Review',active='Results',detail='result-record.html',search='Search by pupil',total=255,chipname='Result status',intro=tabs(0),
 chips=[('all','All',255),('submitted','Submitted',38),('approved','Approved',212),('returned','Returned',5)],default='submitted',cols=['Pupil','Subject','Class','Status','Updated'],
 filters=[('section','Section',['Early Years','Primary School','Secondary School']),('class','Class',ADMIT)],
 rows=[dict(name=n,sub=T1,q=n+' '+s,tags=t,f=[sec,cl],cells=[s,c,B(st,k),u],aria=n+', '+s) for n,s,c,st,k,t,sec,cl,u in RV]))
RC=[('Chinedu Okonkwo','Primary 4 A','Compiled','ok','compiled','Primary School','Primary 4','16 Nov 2026'),('Amara Eze','Primary 4 A','Compiled','ok','compiled','Primary School','Primary 4','16 Nov 2026'),('Somtochukwu Obi','Primary 5 B','Not compiled','warn','pending','Primary School','Primary 5','&mdash;'),('Zainab Bello','SS 1 A','Compiled','ok','compiled','Secondary School','SS 1','15 Nov 2026'),('Hauwa Bello','Nursery 2 A','Not compiled','warn','pending','Early Years','Nursery 2','&mdash;')]
lst(dict(file='report-cards.html',title='Results',sub='All sections · Report cards',active='Results',detail='#',search='Search by pupil',total=198,chipname='Card status',intro=tabs(1),
 chips=[('all','All',198),('compiled','Compiled',171),('pending','Not compiled',27)],default='all',cols=['Pupil','Class','Term','Card status','Compiled'],
 filters=[('section','Section',['Early Years','Primary School','Secondary School']),('class','Class',ADMIT)],
 rows=[dict(name=n,q=n,tags=t,f=[sec,cl],href='#',cells=[c,T1,B(s,k),d],aria=n) for n,c,s,k,t,sec,cl,d in RC]))
SC=[('CA 1',17,20),('CA 2',16,20),('Exam',44,60)]
def scores(): return mt(['Component','Maximum','Score'],[[a,m,s] for a,s,m in SC]+[['<b>Total</b>','100','<b>77</b>'],['Grade','','B']],num=[1,2])
def rrec(own=False):
    R['r']='head' if own else 'admin'
    s=[('Pupil','Chinedu Okonkwo'),('Subject','English'),('Class and arm','Primary 4 · A'),('Term',T1),('Submitted by','Mr Ifeanyi Eze (you)' if own else 'Mrs Chinwe Obi'),('Submitted','14 Nov 2026')]
    ret='<div class="confirm neutral" id="ret"><label for="why" style="font-weight:700;display:block;margin-bottom:6px">Reason for returning (the teacher sees this)</label><textarea class="inp" id="why" rows="3"></textarea><div class="agroup" style="margin-top:12px"><button class="btn" type="button">Return result</button><a class="btn alt" href="#top">Cancel</a></div></div>'
    if own: rec(dict(file='result-record-own.html',name='Chinedu Okonkwo, English',sub='Primary 4 A · '+T1,active='Results',back='results-review.html',list='Results',badges=B('Submitted','info'),note='<div class="note-box">You submitted these scores yourself, so another reviewer approves them.</div>',sum=s,extra=card('Scores',scores()),pri=None,hint='<p class="muted" style="margin:0">Approve and Return are hidden on your own submission.</p>'))
    else: rec(dict(file='result-record.html',name='Chinedu Okonkwo, English',sub='Primary 4 A · '+T1,active='Results',back='results-review.html?status=submitted',list='Results',badges=B('Submitted','info')+B('Primary School','info'),sum=s,extra=card('Scores',scores()),pri=('Approve result','#k1'),sec=[('Return for correction','#ret')],hint=confirm('k1','Approve this result? The teacher is told and the scores are locked.','Approve result')+ret))
    R['r']='admin'
rrec();rrec(True)
# 7 Teaching workspace
PU=[('Amara Eze',17,15,44),('Chinedu Okonkwo',17,16,44),('Favour Eze',14,12,38),('Ifunanya Agu',18,17,51),('Kelechi Okafor',16,16,40),('Nkem Okafor',12,13,35),('Tobenna Ani',19,18,52),('Zainab Bello',15,14,47)]
def teach(st=''):
    ro=st=='submitted';rt=st=='returned'
    rows=''
    for i,(n,a,b,c) in enumerate(PU):
        bad=rt and i in(2,5)
        def cell(v,mx,k):
            if ro: return f'<td class="sc">{v}</td>'
            return f'<td><input inputmode="numeric" pattern="[0-9]*" type="text" value="{v}" aria-label="{k} for {n}, out of {mx}"'+(' class="bad" aria-invalid="true"' if bad and k=='CA 2' else '')+'></td>'
        stt=B('Returned','warn') if bad else (B('Submitted','info') if ro else B('Draft'))
        rows+=f'<tr><td><b>{n}</b></td>{cell(a,20,"CA 1")}{cell(b,20,"CA 2")}{cell(c,60,"Exam")}<td class="tot sc">{a+b+c}</td><td>{stt}</td></tr>'
    grid=f'<div class="sgrid" tabindex="0" role="region" aria-label="Scores, scroll sideways for more columns"><table><thead><tr><th>Pupil</th><th>CA 1 (20)</th><th>CA 2 (20)</th><th>Exam (60)</th><th>Total</th><th>Status</th></tr></thead><tbody>{rows}</tbody></table></div>'
    why='<div class="reason" role="alert"><b>Returned by the Admin on 15 Nov</b>CA 2 scores for Favour Eze and Nkem Okafor look too high. Please check and submit again.</div>' if rt else ''
    note='<div class="note-box">Submitted on 14 Nov. You can edit again if the Admin returns it.</div>' if ro else ''
    acts='' if ro else '<div class="agroup" style="margin-top:16px">'+btn('Submit for review','#k0','')+'<button class="btn alt" type="button">Save draft</button></div>'+confirm('k0','Submit 8 results to the Admin for review? You cannot edit them after submitting unless they are returned.','Submit results')
    pick='<form method="get" action="#" class="inline-add" style="margin-bottom:16px"><div class="field"><label for="cs" style="font-weight:700;display:block;margin-bottom:6px">Class and subject</label><select class="inp" id="cs" name="cs"><option>Primary 4 A · English</option><option>Primary 4 A · Mathematics</option><option>Primary 5 B · English</option></select></div><button class="btn alt" type="submit">Open</button></form>'
    sb=B({'':'Draft','returned':'Returned','submitted':'Submitted'}[st],{'':'','returned':'warn','submitted':'info'}[st])
    pg({'':'results-teaching.html','returned':'results-teaching-returned.html','submitted':'results-teaching-submitted.html'}[st],'Results','Class work · Enter scores','Results',pick+f'<p class="step"><b>Primary 4 A · English · {T1}</b> &nbsp;{sb}</p>'+why+note+grid+acts,role='teacher')
for s in('','returned','submitted'): teach(s)
# 8 Result configuration
def comp(): return mt(['Component','Maximum','Status'],[(['CA 1','20',B('In use, cannot be edited','warn')],rb('View','result-component-locked.html','CA 1')),(['CA 2','20',B('In use, cannot be edited','warn')],rb('View','result-component-locked.html','CA 2')),(['Exam','60',B('In use, cannot be edited','warn')],rb('View','result-component-locked.html','Exam')),(['Project','10',B('Not used yet','ok')],rb('Edit','result-component-form.html?edit','Project'))],num=[1])
def scale(): return mt(['Scale','Bands','Complete?'],[(['Primary grading','A to F, 6 bands',B('Complete, 0 to 100','ok')],rb('Edit','#','Primary grading')),(['Junior secondary grading','A1 to F9, 9 bands',B('Gap: 45 to 49','bad')],rb('Edit','#','Junior secondary grading'))])
def tpl(): return mt(['Template','Status'],[(['Primary report card',B('Active','ok')],rb('Edit','#','Primary report card'))])+'<details class="picker-d" style="margin-top:12px"><summary class="btn alt">Retired templates (2)</summary>'+mt(['Template','Status'],[['Primary report card 2025',B('Retired')],['Primary report card 2024',B('Retired')]])+'</details>'
def cr(): return mt(['Score range','Comment'],[(['70 to 100','Excellent work. Keep it up.'],rb('Edit','#','70 to 100')),(['50 to 69','A good effort. Aim a little higher.'],rb('Edit','#','50 to 69')),(['0 to 49','Needs more support. Please see the class teacher.'],rb('Edit','#','0 to 49'))])
seg='<div class="seg" role="group" aria-label="Section"><a href="#">Early Years</a><a href="#" aria-current="true">Primary School</a><a href="#">Secondary School</a></div>'
pg('result-configuration.html','Result configuration','Primary School · Results','Result configuration',seg+card('Score components',comp(),btn('Add component','result-component-form.html',''))+card('Grade scales',scale(),btn('Add grade scale','#','alt'))+card('Templates',tpl(),btn('Add template','#','alt'))+card('Comment ranges',cr(),btn('Add range','#','alt')))
form(dict(file='result-component-form.html',title='Add score component',sub='Primary School · Result configuration',active='Result configuration',back='result-configuration.html',list='Result configuration',sets=[('Score component','Components can be renamed or have their maximum changed only while no scores use them.',[fld('Name','name',v='Project'),fld('Maximum score','max',v='10')])]))
pg('result-component-locked.html','CA 1','Primary School · Result configuration','Result configuration',crumb('result-configuration.html','Result configuration')+'<div class="locknote">'+ic('lock')+'In use, cannot be edited. Scores have been entered against this component.</div>'+card('Score component',dl([('Name','CA 1'),('Maximum score','20'),('Used by','Primary 1 to Primary 6, First Term 2026/2027')])))
# ================= C. CBT =================
CX=[('Mathematics mid-term test','Mid-term test','Mathematics · Primary 4','22 Nov, 09:00 to 10:00','Scheduled','info','scheduled','Primary School','Primary 4'),('English class test','Class test','English · JSS 1','16 Nov, 10:00 to 10:45','Live','ok','live','Secondary School','JSS 1'),('Basic Science test','Class test','Basic Science · Primary 6','Not scheduled','Draft','','draft','Primary School','Primary 6'),('Numeracy check','Class test','Numeracy · Nursery 3','9 Nov, 09:00 to 09:30','Closed','','closed','Early Years','Nursery 3'),('Chemistry examination','Examination','Chemistry · SS 1','2 Dec, 09:00 to 11:00','Scheduled','info','scheduled','Secondary School','SS 1')]
lst(dict(file='cbt-exams.html',title='CBT exams',sub='All sections · Exams',active='CBT',detail='cbt-exam-record.html',search='Search by exam or subject',total=31,chipname='Exam status',
 intro='<div class="agroup" style="margin-bottom:16px">'+btn('Entrance exams (managed separately)','../wave2a/entrance-exams.html')+btn('Exam types','exam-types.html')+'</div>',
 chips=[('all','All',31),('draft','Draft',4),('scheduled','Scheduled',9),('live','Live',1),('closed','Closed',17)],default='all',cols=['Exam','Type','Subject and class','Schedule','Status'],
 filters=[('section','Section',['Early Years','Primary School','Secondary School']),('class','Class',ADMIT)],
 rows=[dict(name=n,q=n+' '+s,tags=t,f=[sec,cl],cells=[ty,s,sc,B(st,k)],aria=n) for n,ty,s,sc,st,k,t,sec,cl in CX]))
def qs(): return mt(['No.','Question','Type','Mark'],[(['1','What is 7 × 8?','Single answer','2'],rb('Edit','cbt-question-edit.html','question 1')),(['2','Which number is a multiple of 6?','Single answer','2'],rb('Edit','cbt-question-edit.html','question 2')),(['3','Round 4,687 to the nearest hundred.','Single answer','2'],rb('Edit','cbt-question-edit.html','question 3'))])+'<p class="step">Showing 3 of 20 questions.</p>'
def att(): return mt(['Participant','Attempt','Score','Submitted'],[['Amara Eze','1','34 of 40','16 Nov, 10:31'],['Chinedu Okonkwo','1','29 of 40','16 Nov, 10:38']],num=[2])
def prog(l,n,t): return f'<p style="margin:0">{l}: <b>{n} of {t}</b></p><div class="pbar" role="progressbar" aria-valuenow="{n}" aria-valuemin="0" aria-valuemax="{t}" aria-label="{l}"><i style="width:{round(100*n/t)}%"></i></div>'
rec(dict(file='cbt-exam-record.html',name='English class test',sub='JSS 1 · '+T1,active='CBT',back='cbt-exams.html?status=live',list='CBT exams',badges=B('Live','ok')+B('Secondary School','info'),
 sum=[('Type','Class test'),('Subject and class','English · JSS 1'),('Schedule','16 Nov, 10:00 to 10:45'),('Questions','20'),('Total marks','40')],pri=('Add a question','cbt-question-form.html'),sec=[('Bulk upload','cbt-bulk-upload.html')],
 rel=[('Questions',qs()),('Attempts',att()+'<div class="agroup">'+btn('See all results','cbt-results-exam.html','')+'</div>'),('Live progress',prog('Started',24,30)+prog('Submitted',18,30)),('Resit grants',mt(['Pupil','Reason','Status'],[['Somtochukwu Obi','Absent, medical note','Not used yet']])+'<div class="agroup" style="margin-top:12px">'+btn('Grant a resit','#','alt')+'</div>')]))
# 10 Bulk upload
def bulk(st=''):
    ex=mt(['Question','Option A','Option B','Option C','Option D','Option E','Option F','Correct Answer'],[['What is 7 × 8?','54','56','58','64','','','B'],['Pick the prime numbers.','2','4','5','9','','','A:1, C:1']])
    up=card('Upload a CSV file','<label class="drop"><b>Choose a CSV file</b><br><span class="step">Save your spreadsheet as CSV first. Up to 200 questions.</span><br><input type="file" accept=".csv" aria-label="CSV file"></label><div class="agroup" style="margin-top:12px"><button class="btn" type="button">Check file</button></div>')
    lay=card('Column order',ex+'<ul class="reasons"><li>Use Option A to F. At least two options are needed.</li><li><b>Correct Answer</b> is a letter, for example B. The question then carries the exam’s default mark.</li><li>For more than one correct answer, write each letter with its mark, for example A:1, C:1.</li></ul>')
    if st=='':main=up+lay
    else:
        er=st=='errors'
        al=f'<div class="alert bad" role="alert">20 rows read. 2 rows have problems.</div>' if er else f'<div class="alert ok" role="status">{ic("tick")}20 rows read. All 20 are ready to add.</div>'
        pr=card('Problems to fix',mt(['Row','Problem'],[['Row 4','Correct Answer is C but Option C is empty.'],['Row 11','Fewer than two options.']])+'<p>Fix these in your file and upload it again.</p>') if er else ''
        ap=off('Apply 18 questions') if er else '<button class="btn" type="button">Apply 20 questions</button>'
        main=al+pr+'<div class="agroup">'+ap+btn('Cancel','cbt-exam-record.html','alt')+'</div>'
    pg({'':'cbt-bulk-upload.html','errors':'cbt-bulk-upload-errors.html','ready':'cbt-bulk-upload-ready.html'}[st],'Bulk upload questions','English class test · CBT exams','CBT',crumb('cbt-exam-record.html','English class test')+main)
for s in('','errors','ready'): bulk(s)
# 11 Question form
def qf(f,er=False,edit=False):
    op=[('A','54'),('B','56'),('C','58'),('D','64')]
    rows=''.join(f'<div class="qopt"><label class="pick"><input type="radio" name="correct" value="{l}" aria-label="Option {l} is correct"'+(' checked' if edit and l=='B' else '')+f'></label><input class="inp" name="opt{l}" aria-label="Option {l} text" placeholder="Option {l}" value="{"" if er and l in "CD" else (v if edit or er else "")}"></div>' for l,v in op)
    o=f'<div class="full"><fieldset id="correct" style="border:0;padding:0;margin:0"><legend style="font-weight:700;margin-bottom:6px">Options: tick the correct answer</legend><div class="qopts">{rows}</div></fieldset>'+('<p class="msg">Choose the correct answer.</p>' if er else '')+'</div>'
    form(dict(file=f,title='Edit question' if edit else 'Add question',sub='English class test · CBT exams',active='CBT',back='cbt-exam-record.html',list='English class test',state='errors' if er else '',errors=[('prompt','Enter the question.'),('correct','Choose the correct answer.')],
     sets=[('Question','',[fld('Question','prompt','area',v='' if er else ('What is 7 × 8?' if edit else ''),full=True,err='Enter the question.' if er else ''),fld('Type','type',opts=['Single answer','More than one answer'],v='Single answer'),fld('Mark','mark',v='2'),o])]))
qf('cbt-question-form.html');qf('cbt-question-form-errors.html',True);qf('cbt-question-edit.html',edit=True)
# 12 CBT results
lst(dict(file='cbt-results.html',title='CBT results',sub='All sections · Exams',active='CBT results',detail='cbt-results-exam.html',search='Search by exam or subject',total=26,chips=[],default='all',cols=['Exam','Subject and class','Schedule','Submitted'],num=[3],
 rows=[dict(name=n,q=n+' '+s,cells=[s,sc,str(c)],aria=n) for n,s,sc,c in[('English class test','English · JSS 1','16 Nov, 10:00 to 10:45',18),('Numeracy check','Numeracy · Nursery 3','9 Nov, 09:00 to 09:30',22),('Mathematics mid-term test','Mathematics · Primary 4','2 Nov, 09:00 to 10:00',30),('Basic Science test','Basic Science · Primary 6','28 Oct, 10:00 to 10:40',27)]]))
AT=[('Amara Eze','Primary 4 A','1','34 of 40','16 Nov, 10:31'),('Chinedu Okonkwo','Primary 4 A','1','29 of 40','16 Nov, 10:38'),('Somtochukwu Obi','Primary 5 B','2 (resit)','26 of 40','16 Nov, 10:40'),('Tobenna Ani','JSS 2 B','1','37 of 40','16 Nov, 10:29')]
lst(dict(file='cbt-results-exam.html',title='English class test',sub='CBT results · JSS 1',active='CBT results',detail='cbt-attempt.html',search='Search by participant',total=18,chips=[],default='all',cols=['Participant','Attempt','Score','Submitted'],num=[2],
 intro=crumb('cbt-results.html','CBT results')+'<p class="step">18 attempts submitted · 16 Nov, 10:00 to 10:45</p>',rows=[dict(name=n,sub=c,q=n,cells=[a,s,t],aria=n+', attempt '+a) for n,c,a,s,t in AT]))
pg('cbt-attempt.html','Somtochukwu Obi','CBT results · English class test','CBT results',crumb('cbt-results-exam.html','English class test results')+card('Attempt history',mt(['Attempt','Started','Submitted','Score'],[['Attempt 1','16 Nov, 10:01','16 Nov, 10:22','21 of 40'],['Attempt 2 (resit)','16 Nov, 10:02','16 Nov, 10:40','26 of 40']],num=[3])+'<p class="step">The score that counts follows the school’s resit rule.</p>'))
# 13 Exam types
pg('exam-types.html','Exam types','All sections · Exams','CBT',crumb('cbt-exams.html','CBT exams')+card('Exam types',mt(['Exam type','Used by'],[(['Class test','12 exams'],rb('Rename','#','Class test')),(['Mid-term test','8 exams'],rb('Rename','#','Mid-term test')),(['Examination','6 exams'],rb('Rename','#','Examination'))]))+card('Add an exam type','<form method="post" action="#" class="inline-add"><div class="field"><label for="tn" style="font-weight:700;display:block;margin-bottom:6px">Name</label><input class="inp" id="tn" name="name"></div><button class="btn" type="submit">Add type</button></form>'))
# ================= D. PEOPLE =================
def pf(st=''):
    er=st=='errors'
    form(dict(file={'':'parent-form.html','errors':'parent-form-errors.html','saved':'parent-form-saved.html'}[st],title='Create a new parent',sub='For Chinedu Okonkwo · Primary 4 A',active='Parents',back='../wave2a/student-record.html',list='Chinedu Okonkwo',state=st,
     saved='Parent account created and linked to Chinedu Okonkwo. The password is shown once on a printable slip and not again.',pre=('<div class="agroup" style="margin-bottom:16px">'+btn('Print the slip','#','')+btn('Back to Chinedu Okonkwo','../wave2a/student-record.html')+'</div>') if st=='saved' else '',errors=[('pname','Enter the parent’s name.'),('pemail','Enter a valid email address.'),('puser','That username is taken. Try ngozi.okonkwo2.')],
     sets=[('Parent','The password is shown once on a printable slip after you save. It is not emailed and is not shown again.',[fld('Full name','pname',v='' if er else 'Mrs Ngozi Okonkwo',err='Enter the parent’s name.' if er else '',full=True),fld('Email','pemail','email',v='ngozi.okonkwo@example' if er else 'ngozi.okonkwo@example.com',err='Enter a valid email address.' if er else ''),fld('Username','puser',v='ngozi.okonkwo',err='That username is taken. Try ngozi.okonkwo2.' if er else '',hint='Used to sign in.')])]))
for s in('','errors','saved'): pf(s)
print(len(__import__('os').listdir(H.OUT)))
