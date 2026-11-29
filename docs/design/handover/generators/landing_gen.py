from PIL import Image
import os
D='docs/design/landing/';P='assets/photos/'
ADDR="F2/F3 Maluze Street, New GRA, Transekulu, Enugu, Nigeria"
MAP="https://www.google.com/maps/search/?api=1&amp;query=F2%2FF3+Maluze+Street+New+GRA+Transekulu+Enugu+Nigeria"
SITE="https://[PLACEHOLDER-domain]/"
def sup(t): return f'<span class="marker">[SCHOOL TO SUPPLY] {t}</span>'
def img(n,alt,cls='',hero=False):
    w,h=Image.open(D+P+n+'.jpg').size
    return f'<img src="{P}{n}.jpg" alt="{alt}" width="{w}" height="{h}"'+('' if hero else ' loading="lazy"')+(f' class="{cls}"' if cls else '')+'>'
def needles(c=''):
    L=''.join(f'<line x1="48" y1="54" x2="{x}" y2="{y}" style="--i:{i}"/>' for i,(x,y) in enumerate([(8,34),(20,18),(34,6),(48,2),(62,6),(76,18),(88,34)]))
    return f'<svg class="needles {c}" viewBox="0 0 96 56" aria-hidden="true">{L}</svg>'
TITLE="Oakfield Int'l School | Early Years, Primary and Secondary school in Enugu"
DESC="Oakfield Int'l School in New GRA, Transekulu, Enugu: a caring, well-equipped school from Early Years to Secondary. Apply online today."
def head(title,js=False,home=False):
    t=TITLE if home else f"{title} | Oakfield Int'l School"
    seo=f'''<meta name="description" content="{DESC}"><meta property="og:type" content="website"><meta property="og:title" content="{TITLE}"><meta property="og:description" content="{DESC}"><meta property="og:image" content="{SITE}{P}00_HERO_owner_pick_building_exterior.jpg"><meta name="twitter:card" content="summary_large_image">''' if home else ''
    return f'''<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#2E4F56">
<title>{t}</title>{seo}<link rel="icon" href="assets/brand/favicon-temp.png" type="image/png">
<script>document.documentElement.classList.add('js')</script>
<link rel="stylesheet" href="assets/css/landing.css">{'<link rel="preload" as="image" href="'+P+'00_HERO_owner_pick_building_exterior.jpg">' if js else ''}</head><body>
<a href="#main" class="btn btn-gold" style="position:absolute;left:-999px" onfocus="this.style.left='8px'">Skip to content</a>'''
MARK='assets/brand/oakfield_mark_transparent.png';FULL='assets/brand/oakfield_logo_transparent_full.png'
def hdr(closed=False,home=True):
    nav='<nav aria-label="Main"><a href="index.html#divisions">Divisions</a><a href="index.html#life">School life</a><a href="index.html#admissions">Admissions</a><a href="index.html#contact">Contact</a></nav>' if home else ''
    ap='<span class="btn" aria-disabled="true">Admissions closed</span>' if closed else '<a class="btn btn-gold" href="apply.html">Apply now</a>'
    if closed: ap='<span class="btn" aria-disabled="true">Closed</span>'
    return f'<header class="hdr"><div class="wrap"><a class="brand" href="index.html" aria-label="Oakfield home"><img class="logo" src="{MARK}" alt="" width="40" height="40"><span class="nm">Oakfield</span></a>{nav}<a class="link" href="/login">Sign in</a>{ap}</div></header>'
def foot():
    return f'<footer class="ftr"><div class="wrap"><img class="logo" src="{FULL}" alt="Oakfield Int\'l School. Building Beacons of Greatness" width="177" height="150"><p>Oakfield Int\'l School &middot; {ADDR} &middot; {sup("phone")} &middot; {sup("email")}</p><p><a class="tl" href="privacy.html">Privacy</a></p></div></footer>'

def home(closed):
    hero_btns=('<span class="btn" aria-disabled="true">Admissions are closed</span>' if closed else '<a class="btn btn-gold" href="apply.html">Apply now</a>')+'<a class="btn btn-line" href="/login">Sign in</a>'
    adm_note=f'<p class="notice"><strong>Admissions are closed at the moment.</strong> {sup("when applications reopen")}</p>' if closed else '<p><a class="btn btn-teal" href="apply.html">Start your application</a></p>'
    divs=[('07_ey_courtyard_circle','Teachers and Early Years children in yellow tops playing in a circle on green artificial turf in the school courtyard','Early Years','Nursery 1 to 3 and Kindergarten/Creche','Bright, safe spaces where our youngest children learn through play and build confidence, language and friendships.'),
          ('21_class_raised_hands','A teacher at the front of a classroom as pupils at blue desks raise their hands','Primary','Primary 1 to 6','A strong foundation in reading, numeracy and curiosity, with music, chess and sport alongside the classroom.'),
          ('23_secondary_building_signage','The front of the Oakfield Int\'l Secondary School building with its green sign','Secondary','JSS 1 to SS 3','Students are prepared for their examinations and for life, in a school that values character as much as grades.')]
    dcards=''.join(f'<article class="card rv">{img(a,b)}<div class="body"><h3>{c}</h3><p class="small" style="margin:0 0 8px">{d}</p><p style="margin:0">{e}</p></div></article>' for a,b,c,d,e in divs)
    facts=[('One campus, three divisions','Early Years, Primary and Secondary, with a courtyard and play area for our youngest children.'),('More than lessons','Music (strings, guitar, saxophone and drums), chess, table tennis, football and Scrabble.'),('Places to learn','A library and an ICT lab for our pupils.'),('Getting to school',f'School vans carry the Oakfield name. {sup("routes or areas served, if any")}')]
    why=''.join(f'<div class="rv"><h3>{a}</h3><p>{b}</p></div>' for a,b in facts)
    mos=[('00_LIBRARY_owner_pick_shelves','The school library, with blue and white shelves of colourful books','big'),('35_music_band','Pupils in school uniform playing violins, a guitar and a saxophone in a music class',''),('14_chess_a','Pupils in yellow tops sitting at a chess board during a game',''),('29_sports_field_wide','Pupils in yellow sportswear playing on the school\'s green sports field',''),('10_ict_lab','Pupils at computers in the school ICT lab','')]
    mosaic=''.join(f'<figure class="rv {c}">{img(a,b)}</figure>' for a,b,c in mos)
    lead=''.join(f'<div class="rv"><div class="portrait">{sup("portrait")}</div><h3>{sup("name")}</h3><p class="small">{sup("title")}</p></div>' for _ in range(3))
    faqs=[("How do I apply?","Complete the online application form, pay the application fee if one applies, and we will confirm by email. We will send the entrance exam date when it is set."),
    ("Is there an application fee?","Where an application fee applies, the amount is shown on the application form before you pay. You pay securely online through Paystack."),
    ("I paid, but my application page says \u201cStill confirming\u201d. What should I do?","Please do not pay again. Confirmation can take a few minutes. Press \u201cCheck again\u201d on your application page. You will also receive a confirmation email once it is complete."),
    ("Where is the entrance exam taken?","At the school, under supervision. We do not offer the exam at home."),
    ("When do we get sign-in details?","On exam day at the school. After the exam, the same details let you follow your child's progress through admission."),
    ("Will my child in Early Years sit an online exam?","Children applying to Early Years are assessed in person at the school instead of taking an online exam. We will tell you the date."),
    ("Which classes can my child apply for?","Kindergarten/Creche, Nursery 1 to 3, Primary 1 to 6, JSS 1 to 3 and SS 1 to 2, subject to places being available."),
    ("Where is the school?",ADDR+".")]
    faq=''.join(f'<details class="rv"><summary>{q}</summary><p>{a}</p></details>' for q,a in faqs)
    steps=['<strong>Apply online.</strong> Fill in one short form for your child.','<strong>Pay the application fee securely online, if one applies.</strong> The amount is shown on the form before you pay.','<strong>Sit the entrance exam</strong> at the school on the date we send you. The exam is taken at the school, supervised.','<strong>Receive your child\'s sign-in details</strong> at the school on exam day.']
    st=''.join(f'<li><span>{s}</span></li>' for s in steps)
    return head('Home',True,True)+hdr(closed)+f'''<main id="main">
<section class="hero" style="padding:0">{img('00_HERO_owner_pick_building_exterior','The Oakfield school building: a teal and peach block with glass windows beside an empty brick courtyard','slide',True)}{img('04_hero_assembly_building','Pupils in navy uniform lined up at assembly in front of the Oakfield Secondary School building','slide').replace(' src=',' data-src=').replace(' loading="lazy"','')}
<button id="pause" class="pause" type="button" aria-pressed="false">Pause photos</button>
<div class="wrap"><div class="in">{needles('in')}<p class="motto">...Building Beacons of Greatness</p><h1>Oakfield Int'l School</h1><p>A warm, well-equipped school in Enugu where children from Early Years to Secondary are nurtured to become beacons of greatness.</p><div class="row">{hero_btns}</div></div></div></section>
<section id="divisions"><div class="wrap"><h2>Our three divisions</h2><div class="grid3">{dcards}</div></div></section>
<section class="alt"><div class="wrap"><h2>Why Oakfield</h2><div class="grid3 grid4">{why}</div></div></section>
<section id="life"><div class="wrap"><h2>Life at the school</h2><div class="mosaic">{mosaic}</div></div></section>
<section class="alt hideable" id="leadership"><div class="wrap"><h2>Leadership</h2><p>{sup("Proprietor and Heads of Early Years, Primary and Secondary. Hide this whole section at launch if portraits are not ready.")}</p><div class="grid3">{lead}</div></div></section>
<section id="admissions"><div class="wrap split"><div><h2>Admissions</h2><p>Applying takes a few minutes. Here is how it works.</p>{adm_note}<ol class="steps">{st}</ol><p>{sup("key dates: intake opens, closes, entrance exam dates")}</p><p><a class="tl" href="apply-status-awaiting.html">Already applied? Check your application</a></p></div>{img('02_large_hall_exam_setting','Pupils seated apart at desks in the large school hall during an entrance assessment','rv')}</div></section>
<section class="alt"><div class="wrap"><h2>Questions parents ask</h2>{faq}</div></section>
<section id="contact"><div class="wrap"><h2>Contact and visit</h2><p>{ADDR}</p><p>{sup("phone, email, WhatsApp, opening hours (use the school profile contact fields)")}</p><p><a class="btn btn-teal" href="{MAP}" rel="noopener">Get directions</a></p></div></section>
</main>{foot()}<script src="assets/js/home.js" defer></script></body></html>'''
open(D+'index.html','w').write(home(False)); open(D+'index-closed.html','w').write(home(True))

def fld(l,n,t='text',opt=False,err=None,hint=None):
    o=' <span class="opt">(optional)</span>' if opt else ''
    e=f'<p class="msg" id="{n}-e">{err}</p>' if err else ''
    h=f'<p class="hint" id="{n}-h">{hint}</p>' if hint else ''
    d=f' aria-describedby="{n}-h"' if hint else (f' aria-describedby="{n}-e" aria-invalid="true"' if err else '')
    return f'<div class="{"err" if err else ""}"><label for="{n}">{l}{o}</label><input id="{n}" name="{n}" type="{t}"{d}{"" if opt else " required"}>{h}{e}</div>'
def apply(fee=True,errors=False,taken=False,closed=False):
    if closed:
        body=f'<div class="status"><p class="big">Admissions are closed at the moment.</p><p>{sup("when applications reopen")}</p><p><a class="btn btn-teal" href="apply-status-awaiting.html">Check an existing application</a></p></div>'
    else:
        E=lambda m:m if errors else None
        sel='<option value="">Choose a class</option><optgroup label="Early Years">'+''.join(f'<option>{c}</option>' for c in ['Kindergarten/Creche','Nursery 1','Nursery 2','Nursery 3'])+'</optgroup><optgroup label="Primary School">'+''.join(f'<option>{c}</option>' for c in [f'Primary {i}' for i in range(1,7)])+'</optgroup><optgroup label="Secondary School">'+''.join(f'<option>{c}</option>' for c in ['JSS 1','JSS 2','JSS 3','SS 1','SS 2'])+'</optgroup>'
        feebox='<p class="fee">Application fee: &#8358;[amount], paid securely online with Paystack.</p>' if fee else '<p class="fee">There is no application fee.</p>'
        un=fld('Username','username',err=('That username is not available. Please choose another.' if taken else E('Enter a username.')),hint='You will use this to sign in. Sign-in details are given at the school on exam day.')
        steps='<li class="cur">1 Apply</li><li>2 Pay</li><li>3 Exam day</li>' if fee else '<li class="cur">1 Apply</li><li>2 Exam day</li>'
        body=f'''<ol class="prog">{steps}</ol>
<form class="form" method="post" action="/apply" novalidate>
{'<p class="notice" role="alert">Please fix the highlighted fields.</p>' if errors or taken else ''}
<h2>Child</h2>{fld('First name','first',err=E("Enter your child's first name."))}{fld('Surname','surname')}{fld('Other names','other',opt=True)}{fld('Date of birth','dob','date',err=E('Enter a valid date of birth.'))}
<div><label for="gender">Gender</label><select id="gender" name="gender" required><option value="">Choose</option><option>Female</option><option>Male</option></select></div>
<div class="{'err' if errors else ''}"><label for="class">Class applying for</label><select id="class" name="class" required>{sel}</select>{'<p class="msg">Choose a class.</p>' if errors else ''}</div>{fld('Previous school','prev',opt=True)}
<h2 style="margin-top:1.4em">Parent or guardian</h2>{fld('Full name','pname')}{fld('Relationship to child','rel')}{fld('Phone number','phone','tel',err=E('Enter a phone number.'))}{fld('Email','email','email')}{fld('Home address','addr')}{un}
<p><label class="chk"><input type="checkbox" name="consent" required> <span>I agree to how Oakfield uses my family's information, as explained on the <a class="tl-in" href="privacy.html">privacy page</a>.</span></label></p>
{feebox}<button class="btn btn-teal" type="submit" style="width:100%">{'Continue to payment' if fee else 'Submit application'}</button></form>'''
    return head('Apply to Oakfield')+hdr(closed,False)+f'<main id="main" class="calm"><h1>Apply to Oakfield</h1>{body}</main>{foot()}</body></html>'
for n,kw in [('apply',{}),('apply-nofee',{'fee':False}),('apply-errors',{'errors':True}),('apply-username-taken',{'taken':True}),('apply-closed',{'closed':True})]:
    open(D+n+'.html','w').write(apply(**kw))

S={'awaiting':('Awaiting payment','','Your application has been received. Payment is the last step.','<a class="btn btn-teal" href="#" style="width:100%">Continue payment</a>'),
 'confirming':('Still confirming','','We are confirming your payment. <strong>Please do not pay again.</strong> Press \u201cCheck again\u201d in a minute.','<a class="btn btn-teal" href="apply-status-confirming.html" style="width:100%">Check again</a>'),
 'registered':('Registered','ok','Your application and payment are confirmed. The school will send the exam date. Sign-in details will be given at the school on exam day.',''),
 'expired':('Expired','bad','This application has expired. You can start a new one.','<a class="btn btn-teal" href="apply.html" style="width:100%">Start a new application</a>'),
 'closed':('Admissions closed','bad','Admissions are closed at the moment.','')}
for k,(t,c,m,b) in S.items():
    refresh='<p class="small" role="status">This page refreshes by itself.</p>' if k in('awaiting','confirming') else ''
    open(D+f'apply-status-{k}.html','w').write(head('Application status')+hdr(k=='closed',False)+f'<main id="main" class="calm"><h1>Your application</h1><div class="status"><p class="big">[First name]</p><p class="small" style="margin-bottom:6px">Applying for Primary 4</p><p class="pill {c}">{t}</p><p>{m}</p>{b}{refresh}</div><p style="text-align:center"><a class="tl" style="justify-content:center" href="apply.html">Not you? Start a new application</a></p></main>{foot()}</body></html>')

PV=[('Who we are',f"Oakfield Int'l School, {ADDR}. Contact: {sup('privacy contact email')}."),
('What we collect when you apply',"Your child's name, date of birth, gender, the class applied for and previous school; the parent or guardian's name, relationship, phone, email and home address; the username you choose; and the date and time you agreed to this notice."),
('Why we collect it',"To process your child's application, contact you, arrange the entrance exam or assessment, take the application fee, and, if your child is admitted, set up their school records."),
('Payments',"Application fees are paid through Paystack. We do not see or store your card details. We keep the payment reference and amount."),
('Who sees it',"School staff who handle admissions, and Paystack for the payment. We do not sell your information."),
('How long we keep it',f"Applications that are not completed are deleted automatically after 7 days. {sup('how long records are kept for children who sit the exam but are not admitted')} If your child is admitted, the information becomes part of their school record."),
('Your rights',f"You may ask to see, correct or delete the information we hold about your family, subject to our legal duties. Contact us at {sup('privacy contact')}."),
('Complaints',"You may also contact the Nigeria Data Protection Commission. [School to confirm wording with its lawyer]")]
secs=''.join(f'<h2>{a}</h2><p>{b}</p>' for a,b in PV)
open(D+'privacy.html','w').write(head('Privacy')+hdr(False,False)+f'<main id="main" class="calm prose"><h1>Privacy</h1><p class="small">Last updated: {sup("date")}</p>{secs}</main>{foot()}</body></html>')
