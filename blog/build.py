#!/usr/bin/env python3
"""Builds the Chai Break pages in website/chai-break/, and refreshes website/sitemap.xml and the article list in website/llms.txt.

Run: python3 build.py (from the top folder; it also builds the home and About pages)
English: full articles, one file each in blog/articles/, see blog/articles.py. After a new article or title, run node blog/cards.cjs first.
Other languages: short answers in blog/content/<language>.txt, each linked to the full English article of the same name.
Each language file holds the same answers in the same order:
  # slug   T: question   A: short answer   H: list heading   - list item   N: closing note
  C: call to action, as "call | text" (call back form) or "ask | text" (WhatsApp)   S: source name | link
Every answer must have a call to action and at least one source, or the build stops.
"""
import html, json, pathlib, re, shutil, sys
from email.utils import format_datetime
from datetime import datetime, timezone
from urllib.parse import quote

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
import articles

ROOT = pathlib.Path(__file__).resolve().parent.parent
OUT = ROOT / "website" / "chai-break"
SITE = "https://ownwaire.com"
PUBLISHED = CHECKED = UPDATED = "2026-12-27"  # the short answers; UPDATED: home and About pages
LISTED = "2026-12-29"  # the start pages of Chai Break
WHATSAPP = "https://wa.me/917980371510"

# name in its own language, font, blog name, tagline, intro, all answers, more answers, source, checked on, date,
# AI note, tell us, ask heading, ask button, call heading, call button, language label, then the menu: how it works, questions, about, menu
KEYS = "lang font name tag intro all more source checked date ai tell ask askb call callb pick how qs about menu".split()
# This order is the order of the language links: English, then by number of speakers in India (Census 2011)
UI = {
    "en": ["English", "", "Chai Break", "Answers before your chai goes cold.", "Clear, detailed guides to the questions business owners search for: money, rules, people, software and growth.", "All articles", "Read next", "Sources", "Last updated", "", "Written with the help of AI, with facts from the sources above. Found a mistake?", "Tell us", "What should we answer next?", "Ask on WhatsApp", "What should your software do next?", "Request a call back", "Language", "How it works", "Questions", "About", "Menu"],
    "hi": ["हिन्दी", "Devanagari", "चाय ब्रेक", "चाय ठंडी होने से पहले जवाब।", "बिज़नेस मालिक जो सवाल खोजते हैं, उनके छोटे और काम के जवाब।", "सभी जवाब", "और जवाब", "स्रोत और आगे पढ़ें", "जाँच की तारीख़:", "27 दिसंबर 2026", "AI की मदद से लिखा गया। कोई ग़लती दिखी?", "हमें बताएँ", "अगला जवाब किस सवाल का दें?", "WhatsApp पर पूछें", "आपका सॉफ़्टवेयर आगे क्या करे?", "कॉल बैक माँगें", "भाषा", "यह कैसे काम करता है", "सवाल-जवाब", "हमारे बारे में", "मेन्यू"],
    "bn": ["বাংলা", "Bangla", "চা ব্রেক", "চা ঠান্ডা হওয়ার আগেই উত্তর।", "ব্যবসার মালিকেরা যে প্রশ্নগুলি খোঁজেন, তার ছোট ও কাজের উত্তর।", "সব উত্তর", "আরও উত্তর", "সূত্র ও আরও পড়ুন", "যাচাইয়ের তারিখ:", "২৭ ডিসেম্বর ২০২৬", "AI-এর সাহায্যে লেখা। কোনো ভুল চোখে পড়ল?", "আমাদের জানান", "এরপর কোন প্রশ্নের উত্তর দেব?", "WhatsApp-এ জিজ্ঞাসা করুন", "আপনার সফটওয়্যার এরপর কী করবে?", "কল ব্যাক চান", "ভাষা", "এটি কীভাবে কাজ করে", "প্রশ্ন", "আমাদের সম্পর্কে", "মেনু"],
    "mr": ["मराठी", "Devanagari", "चहा ब्रेक", "चहा थंड होण्याआधी उत्तर.", "व्यवसाय मालक शोधतात त्या प्रश्नांची छोटी, उपयोगी उत्तरे.", "सर्व उत्तरे", "आणखी उत्तरे", "स्रोत आणि अधिक वाचन", "तपासणीची तारीख:", "27 डिसेंबर 2026", "AI च्या मदतीने लिहिले आहे. चूक दिसली?", "आम्हाला सांगा", "पुढे कोणत्या प्रश्नाचे उत्तर देऊ?", "WhatsApp वर विचारा", "तुमच्या सॉफ्टवेअरने पुढे काय करावे?", "कॉल बॅक मागा", "भाषा", "हे कसे काम करते", "प्रश्न", "आमच्याबद्दल", "मेनू"],
    "te": ["తెలుగు", "Telugu", "టీ బ్రేక్", "టీ చల్లారేలోపు సమాధానం.", "వ్యాపార యజమానులు వెతికే ప్రశ్నలకు చిన్న, ఉపయోగకరమైన సమాధానాలు.", "అన్ని సమాధానాలు", "మరిన్ని సమాధానాలు", "ఆధారాలు, మరింత చదవడానికి", "సరిచూసిన తేదీ:", "27 డిసెంబర్ 2026", "AI సహాయంతో రాసినది. ఏదైనా తప్పు కనిపించిందా?", "మాకు చెప్పండి", "తర్వాత ఏ ప్రశ్నకు సమాధానం ఇవ్వాలి?", "WhatsAppలో అడగండి", "మీ సాఫ్ట్‌వేర్ తర్వాత ఏం చేయాలి?", "కాల్ బ్యాక్ కోరండి", "భాష", "ఇది ఎలా పనిచేస్తుంది", "ప్రశ్నలు", "మా గురించి", "మెనూ"],
    "ta": ["தமிழ்", "Tamil", "டீ பிரேக்", "டீ ஆறுவதற்குள் பதில்.", "தொழில் உரிமையாளர்கள் தேடும் கேள்விகளுக்குச் சுருக்கமான, பயனுள்ள பதில்கள்.", "எல்லா பதில்களும்", "மேலும் பதில்கள்", "ஆதாரங்கள், மேலும் படிக்க", "சரிபார்த்த தேதி:", "27 டிசம்பர் 2026", "AI உதவியுடன் எழுதப்பட்டது. ஏதாவது தவறு உள்ளதா?", "எங்களிடம் சொல்லுங்கள்", "அடுத்து எந்தக் கேள்விக்குப் பதில் தரலாம்?", "WhatsApp-இல் கேளுங்கள்", "உங்கள் மென்பொருள் அடுத்து என்ன செய்ய வேண்டும்?", "அழைப்பைக் கோருங்கள்", "மொழி", "எப்படி வேலை செய்கிறது", "கேள்விகள்", "எங்களைப் பற்றி", "மெனு"],
    "gu": ["ગુજરાતી", "Gujarati", "ચા બ્રેક", "ચા ઠંડી થાય તે પહેલાં જવાબ.", "બિઝનેસ માલિકો જે પ્રશ્નો શોધે છે, તેના ટૂંકા અને ઉપયોગી જવાબ.", "બધા જવાબ", "વધુ જવાબ", "સ્રોત અને વધુ વાંચન", "ચકાસણી તારીખ:", "27 ડિસેમ્બર 2026", "AIની મદદથી લખાયેલું. કોઈ ભૂલ દેખાઈ?", "અમને જણાવો", "હવે કયા પ્રશ્નનો જવાબ આપીએ?", "WhatsApp પર પૂછો", "તમારું સોફ્ટવેર હવે શું કરે?", "કૉલ બેક માગો", "ભાષા", "તે કેવી રીતે કામ કરે છે", "પ્રશ્નો", "અમારા વિશે", "મેનૂ"],
    "kn": ["ಕನ್ನಡ", "Kannada", "ಟೀ ಬ್ರೇಕ್", "ಟೀ ತಣ್ಣಗಾಗುವ ಮೊದಲೇ ಉತ್ತರ.", "ವ್ಯವಹಾರದ ಮಾಲೀಕರು ಹುಡುಕುವ ಪ್ರಶ್ನೆಗಳಿಗೆ ಚಿಕ್ಕ, ಉಪಯುಕ್ತ ಉತ್ತರಗಳು.", "ಎಲ್ಲಾ ಉತ್ತರಗಳು", "ಇನ್ನಷ್ಟು ಉತ್ತರಗಳು", "ಮೂಲಗಳು ಮತ್ತು ಹೆಚ್ಚಿನ ಓದು", "ಪರಿಶೀಲಿಸಿದ ದಿನಾಂಕ:", "27 ಡಿಸೆಂಬರ್ 2026", "AI ಸಹಾಯದಿಂದ ಬರೆಯಲಾಗಿದೆ. ತಪ್ಪು ಕಂಡಿತೇ?", "ನಮಗೆ ತಿಳಿಸಿ", "ಮುಂದೆ ಯಾವ ಪ್ರಶ್ನೆಗೆ ಉತ್ತರಿಸೋಣ?", "WhatsAppನಲ್ಲಿ ಕೇಳಿ", "ನಿಮ್ಮ ಸಾಫ್ಟ್‌ವೇರ್ ಮುಂದೆ ಏನು ಮಾಡಬೇಕು?", "ಕಾಲ್ ಬ್ಯಾಕ್ ಕೇಳಿ", "ಭಾಷೆ", "ಇದು ಹೇಗೆ ಕೆಲಸ ಮಾಡುತ್ತದೆ", "ಪ್ರಶ್ನೆಗಳು", "ನಮ್ಮ ಬಗ್ಗೆ", "ಮೆನು"],
}
UI = {k: dict(zip(KEYS, v, strict=True)) for k, v in UI.items()}
# Careers in the menu. The page itself is in English only
for k, v in {"en": "Careers", "hi": "करियर", "bn": "কেরিয়ার", "mr": "करिअर", "te": "ఉద్యోగాలు", "ta": "வேலைவாய்ப்பு", "gu": "કરિયર", "kn": "ಉದ್ಯೋಗಗಳು"}.items():
    UI[k]["careers"] = v

# Shown under the short answers: read the full article, and more articles, both in English
for k, v in {"hi": ("पूरा लेख अंग्रेज़ी में पढ़ें", "और लेख, अंग्रेज़ी में"), "bn": ("পুরো লেখাটি ইংরেজিতে পড়ুন", "আরও লেখা, ইংরেজিতে"), "mr": ("संपूर्ण लेख इंग्रजीत वाचा", "आणखी लेख, इंग्रजीत"),
             "te": ("పూర్తి వ్యాసాన్ని ఇంగ్లిష్‌లో చదవండి", "మరిన్ని వ్యాసాలు, ఇంగ్లిష్‌లో"), "ta": ("முழுக் கட்டுரையை ஆங்கிலத்தில் படியுங்கள்", "மேலும் கட்டுரைகள், ஆங்கிலத்தில்"),
             "gu": ("આખો લેખ અંગ્રેજીમાં વાંચો", "વધુ લેખ, અંગ્રેજીમાં"), "kn": ("ಪೂರ್ಣ ಲೇಖನವನ್ನು ಇಂಗ್ಲಿಷ್‌ನಲ್ಲಿ ಓದಿ", "ಇನ್ನಷ್ಟು ಲೇಖನಗಳು, ಇಂಗ್ಲಿಷ್‌ನಲ್ಲಿ")}.items():
    UI[k]["full"], UI[k]["english"] = v

CSS = """:root{color-scheme:light dark;--mint:#90ebb2;--indigo:#3b40d0;--bg:light-dark(#fff,#0e0e0e);--ink:light-dark(#000,#fff);--soft:light-dark(#4b4b45,#c4c4b9);--line:light-dark(#d9d9cd,#3a3a35);--act:light-dark(#3b40d0,#90ebb2)}
*{box-sizing:border-box;min-width:0}
body{margin:0;background:var(--bg);color:var(--ink);font:400 18px/1.55 "Anek Latin",system-ui,sans-serif;overflow-x:clip}
h1,h2,h3,p,ul{margin:0;padding:0}ul{list-style:none}
h1{font-size:clamp(34px,5vw,56px);font-weight:800;line-height:1.08;letter-spacing:-.015em;text-wrap:balance}
h2{font-size:clamp(25px,3vw,32px);font-weight:800;line-height:1.15}
a{color:inherit;text-underline-offset:4px}
:focus-visible{outline:3px solid var(--act);outline-offset:2px}.dark :focus-visible,header :focus-visible,footer :focus-visible{outline-color:var(--mint)}
.in{max-width:1200px;margin-inline:auto}
header,footer,.dark{background:#000;color:#fff;padding-inline:max(5vw,16px)}
header{padding-block:10px}header .in{display:flex;align-items:center;gap:12px 28px}
.brand{font-weight:800;font-size:22px;text-decoration:none;margin-right:auto;white-space:nowrap;padding:10px 0}
.btn{display:inline-flex;align-items:center;min-height:44px;background:var(--mint);color:#000;font-weight:700;font-size:17px;text-decoration:none;border-radius:8px;padding:9px 18px 6px;line-height:1.3}
.dark{padding-block:clamp(28px,4vw,52px) clamp(40px,5vw,72px)}
.langs{display:flex;flex-wrap:wrap;gap:8px}
.langs a{display:inline-flex;align-items:center;min-height:44px;padding:6px 14px 4px;border:1px solid #ffffff59;border-radius:8px;text-decoration:none;font-size:17px;font-weight:500}
.langs a:hover{border-color:#fff}.langs a[aria-current]{background:#fff;color:#000;font-weight:700}
.top{display:grid;grid-template-columns:minmax(0,1fr) 260px;gap:32px 64px;align-items:center;margin-top:clamp(28px,4vw,48px)}
.top p{font-size:clamp(20px,2.2vw,25px);font-weight:600;line-height:1.35;margin-top:16px;color:var(--mint)}
.top p+p{font-size:19px;font-weight:400;color:#fff;margin-top:8px;max-width:62ch}
.cup{width:100%;max-width:260px;height:auto;display:block}
main{padding:clamp(28px,4vw,56px) max(5vw,16px) clamp(48px,6vw,88px)}
.list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 64px}
.list li{border-top:1px solid var(--line);padding:22px 0 26px}
.list a{font-size:23px;font-weight:700;line-height:1.25;text-decoration:none;display:block;padding-bottom:6px}.list a:hover{text-decoration:underline}
.list p{color:var(--soft)}
.back{display:inline-block;font-weight:500;padding:10px 0;margin-top:20px}
.dark h1{max-width:22ch}.art .dark{padding-bottom:0;margin-bottom:0}
.short{position:relative;background:var(--mint);color:#000;font-size:clamp(20px,2vw,23px);font-weight:600;line-height:1.45;border-radius:0 22px 22px 22px;padding:24px 28px 20px;margin-top:32px;max-width:44em}
.art .dark::after{content:"";display:block;height:clamp(32px,4vw,48px)}
.body{max-width:44em}
.body h2{margin-bottom:8px}
.pts li{border-top:1px solid var(--line);padding:14px 0 12px;font-size:19px}.pts li:first-child{border-top:0}
.note{border-left:6px solid var(--indigo);padding:4px 0 2px 18px;margin-top:24px;font-weight:600;font-size:19px}
.cta{background:var(--indigo);color:#fff;border-radius:12px;padding:24px 28px;margin-top:32px;display:flex;align-items:center;justify-content:space-between;gap:16px 32px}.cta p{font-size:21px;font-weight:700;line-height:1.35}.cta .btn{flex:none}.cta :focus-visible{outline-color:#fff}
.src{margin-top:36px}.src h2{font-size:20px;margin-bottom:4px}.src a{display:inline-block;color:var(--act);font-weight:600;padding:8px 0 6px}
.meta{color:var(--soft);font-size:16px;margin-top:16px}.meta a{color:var(--act);font-weight:600;overflow-wrap:anywhere}
.more{margin-top:clamp(44px,5vw,64px)}.more h2{margin-bottom:18px}
.end{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:32px 64px;background:var(--indigo);color:#fff;border-radius:12px;padding:clamp(24px,4vw,44px);margin-top:clamp(40px,5vw,64px)}
.end .btn{margin-top:18px}.end :focus-visible{outline-color:#fff}
footer{padding-block:24px}footer .in{display:flex;flex-wrap:wrap;gap:4px 24px;align-items:center}footer a{font-weight:500;padding:10px 0}
@media(max-width:640px){.cta{flex-direction:column;align-items:flex-start;padding:22px 20px}}
@media(max-width:760px){.top{grid-template-columns:minmax(0,1fr)}.cup{max-width:150px;grid-row:1}.list,.end{grid-template-columns:minmax(0,1fr)}}
@media(max-width:480px){.brand{font-size:20px}.btn{font-size:16px;padding-inline:12px}.short{padding:20px 20px 16px}}
/* Indian scripts need more height and no tightening */
:lang(hi),:lang(gu),:lang(mr),:lang(bn),:lang(ta),:lang(te),:lang(kn){letter-spacing:0}
html:not(:lang(en)) h1{line-height:1.28;font-size:clamp(30px,4.4vw,50px)}html:not(:lang(en)) h2{line-height:1.35}h1,h2,.list a{overflow-wrap:anywhere}
@media(max-width:480px){html:lang(ta) h1{font-size:26px}html:lang(ta) h2{font-size:22px}html:lang(ta) header .btn{font-size:14px;white-space:nowrap}html:lang(ta) .list>li>a{font-size:20px}}
.enlist{margin-top:clamp(44px,5vw,64px)}.enlist h2{margin-bottom:14px}.enlist li a{font-size:20px}.fullart{display:inline-block;color:var(--act);font-weight:700;font-size:19px;padding:12px 0;margin-top:14px}
/* English start page */
.find{display:flex;gap:10px;margin-top:26px;max-width:520px}.find input{flex:1;min-height:50px;font:inherit;color:#000;background:#fff;border:0;border-radius:8px;padding:6px 16px 3px}.find[hidden]{display:none}
.chips{display:flex;flex-wrap:wrap;gap:8px 24px;margin-bottom:clamp(24px,3vw,36px)}.chips a{font-weight:600;color:var(--act);padding:10px 0}
.lead{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.15fr);gap:24px 56px;align-items:center;margin-bottom:clamp(36px,5vw,64px)}.lead img{width:100%;height:auto;border-radius:12px;display:block}.lead a{text-decoration:none}.lead h2 a:hover{text-decoration:underline}.lead h2{font-size:clamp(28px,3.4vw,42px);margin:6px 0 12px}.lead p{color:var(--soft)}
.topic{margin-top:clamp(36px,4vw,56px);scroll-margin-top:90px}.topic h2{margin-bottom:16px}.by{color:var(--soft);font-size:16px}.list .by{margin-top:8px}.none{font-size:20px;padding:20px 0}
[hidden]{display:none!important}
/* English articles */
.dark .by{color:#c4c4b9;margin-top:14px}.dark .by a{color:var(--mint)}
.two{display:grid;grid-template-columns:minmax(0,40em) 250px;justify-content:space-between;gap:0 56px;align-items:start}.two .txt{grid-column:1;grid-row:1}
.toc{grid-column:2;grid-row:1;position:sticky;top:96px;font-size:16px}.toc b,.toc summary{font-weight:700;font-size:17px}.toc li a{display:block;padding:7px 0 5px;text-decoration:none;line-height:1.35;color:var(--soft)}.toc li a:hover{color:var(--ink);text-decoration:underline}
.toc.small{display:none}
.txt{font-size:19px;line-height:1.62}.txt>*+*{margin-top:18px}.txt h2{margin-top:46px;scroll-margin-top:90px}.txt h3{font-size:22px;font-weight:700;line-height:1.3;margin-top:30px}.txt h2+*{margin-top:12px}.txt h3+*{margin-top:8px}
.txt p a,.txt li a,.txt td a{color:var(--act);font-weight:600}
.txt ul:not(.src ul),.txt ol{padding-left:1.25em}.txt ul:not(.src ul){list-style:disc}.txt li+li{margin-top:9px}.txt li::marker{color:var(--act);font-weight:700}
.txt table{width:100%;border-collapse:collapse;font-size:17px;line-height:1.45}.txt th{text-align:left;font-weight:700;border-bottom:2px solid var(--ink);padding:8px 14px 6px 0;vertical-align:bottom}.txt td{border-bottom:1px solid var(--line);padding:12px 14px 9px 0;vertical-align:top}
.txt blockquote{margin-inline:0;border-left:6px solid var(--mint);padding:6px 0 4px 20px;font-weight:500}.txt blockquote p+p{margin-top:8px}
.calc{border:2px solid var(--act);border-radius:12px;padding:22px 24px 18px;margin-top:26px!important}.calc h3{margin:0}.ins{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px 20px;margin-top:14px;align-items:end}.calc label{font-size:16px;font-weight:600;line-height:1.3}.calc input{display:block;width:100%;margin-top:6px;min-height:48px;font:inherit;font-size:19px;font-weight:500;color:var(--ink);background:var(--bg);border:1px solid var(--soft);border-radius:8px;padding:6px 12px 2px}
.calc dl{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px 24px;margin:20px 0 10px}.calc dt{font-size:16px;color:var(--soft)}.calc dd{margin:0;font-size:28px;font-weight:800;line-height:1.2}.calc p{font-size:16px;color:var(--soft)}
.txt .cta{margin-top:40px}.txt .src{margin-top:44px}.lead .by{margin-top:10px}
.share{display:flex;flex-wrap:wrap;gap:6px 24px;align-items:center;font-size:17px}.share a,.share button{font:inherit;font-weight:600;color:var(--act);background:none;border:0;padding:10px 0;cursor:pointer;text-decoration:underline;text-underline-offset:4px}
@media(max-width:940px){.two{grid-template-columns:minmax(0,1fr)}.toc:not(.small){display:none}.toc.small{display:block;position:static;grid-column:1;grid-row:auto;border-block:1px solid var(--line);margin-bottom:26px;padding:6px 0}.toc.small summary{cursor:pointer;padding:10px 0 8px}.two .txt{grid-row:auto}}
@media(max-width:760px){.lead{grid-template-columns:minmax(0,1fr)}}
@media(max-width:640px){.txt{font-size:18px}.txt table,.txt tbody,.txt tr,.txt td{display:block}.txt thead{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}.txt tr{border-top:1px solid var(--line);padding:12px 0 10px}.txt td{border:0;padding:3px 0}.txt td:first-child{font-weight:700}.txt td:not(:first-child)::before{content:attr(data-l) ": ";color:var(--soft)}.txt td[data-l=""]::before{content:""}.calc{padding:20px 18px 16px}}
@media(max-width:400px){.ins{grid-template-columns:minmax(0,1fr)}}
html:not(:lang(en)) .list>li>a{line-height:1.4}html:not(:lang(en)) body{line-height:1.65}
"""

CUP = """<svg class="cup" viewBox="0 0 260 260" aria-hidden="true"><g fill="none" stroke="#fff" stroke-width="9" stroke-linecap="round"><path d="M96 62c-14-16 14-26 0-44"/><path d="M130 62c-14-16 14-26 0-44"/><path d="M164 62c-14-16 14-26 0-44"/></g><path fill="#fff" d="M62 84h136l-16 146a14 14 0 0 1-14 12H92a14 14 0 0 1-14-12z"/><path fill="#c97b3d" d="M71 112h118l-12 110a8 8 0 0 1-8 7H91a8 8 0 0 1-8-7z"/><path fill="#90ebb2" d="M130 134a34 34 0 1 1-17 63l-14 5 5-14a34 34 0 0 1 26-54z"/><path fill="none" stroke="#000" stroke-width="7" stroke-linecap="round" stroke-linejoin="round" d="M115 169l11 12 20-25"/></svg>"""

esc = html.escape


def load(code):
    arts, a = [], None
    for n, line in enumerate((ROOT / "blog/content" / f"{code}.txt").read_text("utf-8").splitlines(), 1):
        line = line.strip()
        if not line:
            continue
        if line.startswith("# "):
            a = {"slug": line[2:], "items": [], "S": []}
            arts.append(a)
        elif line.startswith("- "):
            a["items"].append(line[2:])
        elif line[:3] in ("T: ", "A: ", "H: ", "N: "):
            assert line[0] not in a, f"{code}.txt:{n} repeats {line[0]}"
            a[line[0]] = line[3:]
        elif line.startswith("C: "):
            a["C"] = [x.strip() for x in line[3:].split("|", 1)]
            assert a["C"][0] in ("call", "ask") and a["C"][1], f"{code}.txt:{n}: write C: call | text, or C: ask | text"
        elif line.startswith("S: "):
            a["S"].append([x.strip() for x in line[3:].split("|")])
        else:
            raise SystemExit(f"{code}.txt:{n}: cannot read this line: {line}")
    return arts


def home(code):
    return "/" if code == "en" else f"/{code}/"


def about(code):
    return home(code) + "about.html"


def path(code, slug=""):
    return "/chai-break/" + ("" if code == "en" else code + "/") + (slug + "/" if slug else "")


def page(code, slug, title, desc, ld, body, cls="", langs_in=None, head="", image="/chai-break/img/start.png"):
    u = UI[code]
    fam = "Anek+Latin:wght@400;500;600;700;800"
    if u["font"]:
        fam += f"&family=Anek+{u['font']}:wght@400;500;600;700;800"
    # The language menu shows every language's own name, so fetch just those letters for the others.
    names = "".join(sorted(set("".join(v["lang"] for v in UI.values()))))
    menu = "&".join("family=Anek+" + f + ":wght@500" for f in ["Devanagari", "Gujarati", "Bangla", "Tamil", "Telugu", "Kannada"] if f != u["font"])
    stack = ",".join(f'"Anek {f}"' for f in ["Latin"] + ([u["font"]] if u["font"] else []) + ["Devanagari", "Gujarati", "Bangla", "Tamil", "Telugu", "Kannada"])
    langs_in = list(UI) if langs_in is None else langs_in
    alt = "".join(f'<link rel="alternate" hreflang="{c}" href="{SITE}{path(c, slug)}">\n' for c in langs_in)
    alt += f'<link rel="alternate" hreflang="x-default" href="{SITE}{path("en", slug)}">'
    url = SITE + path(code, slug)
    return f"""<!DOCTYPE html>
<html lang="{code}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{esc(title)}</title>
<meta name="description" content="{esc(desc)}">
<link rel="canonical" href="{url}">
{alt}
<link rel="icon" type="image/png" href="/icon.png">
<meta property="og:title" content="{esc(title)}">
<meta property="og:description" content="{esc(desc)}">
<meta property="og:url" content="{url}">
<meta property="og:type" content="{'article' if slug else 'website'}">
<meta property="og:image" content="{SITE}{image}">
<meta name="twitter:card" content="summary_large_image">
<link rel="alternate" type="application/rss+xml" title="Chai Break" href="/chai-break/feed.xml">
{head}<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family={fam}&display=swap">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?{menu}&text={quote(names)}&display=swap">
<link rel="stylesheet" href="/chai-break/style.css?v=2">
<link rel="stylesheet" href="/nav.css?v=5">
<script src="/nav.js?v=4" defer></script>
<style>body{{font-family:{stack},system-ui,sans-serif}}</style>
<script type="application/ld+json">{json.dumps(ld, ensure_ascii=False).replace('</', '<\\/')}</script>
</head>
<body{cls}>
<header><div class="in"><a class="brand" href="{home(code)}" aria-label="ownwAIre">ownw<b>AI</b>re</a><nav id="menu" aria-label="{esc(u['menu'])}"><a href="{home(code)}#how">{esc(u['how'])}</a><a href="{home(code)}#questions">{esc(u['qs'])}</a><a href="{path(code)}" aria-current="{'true' if slug else 'page'}">{esc(u['name'])}</a><a href="{about(code)}">{esc(u['about'])}</a><a href="/careers/" hreflang="en">{esc(u['careers'])}</a></nav><a class="btn" href="{home(code)}#call">{esc(u['callb'])}</a><button class="menu" type="button" aria-expanded="false" aria-controls="menu" aria-label="{esc(u['menu'])}"><svg viewBox="0 0 24 24" aria-hidden="true"><path class="bars" d="M3 6h18M3 12h18M3 18h18"/><path class="x" d="M5 5l14 14M19 5L5 19"/></svg></button></div></header>
{body}
<footer><div class="in"><a class="brand" href="{home(code)}">ownwAIre</a><a href="{path(code)}">{esc(u['name'])}</a><a href="{about(code)}">{esc(u['about'])}</a><a href="{WHATSAPP}" lang="en">WhatsApp</a><a href="mailto:hello@ownwaire.com" lang="en">hello@ownwaire.com</a><a href="https://www.reddit.com/r/ownwAIre/" lang="en">Reddit community</a><a href="/careers/" lang="en">Careers</a><a href="/privacy.html" lang="en">Privacy policy</a></div></footer>
</body>
</html>
"""


def lang_links(code, url):
    """Four languages: English and the next two, then the page's own or the next. The others open under a button."""
    first = list(UI)[:4]
    if code not in first:
        first[3] = code
    rest = [c for c in UI if c not in first]
    a = lambda c: f'<a href="{url(c)}" lang="{c}" hreflang="{c}"{" aria-current=page" if c == code else ""}>{UI[c]["lang"]}</a>'
    return ("".join(map(a, first)) + f'<details class="more"><summary aria-label="+{len(rest)}, {esc(UI[code]["pick"])}">+{len(rest)}'
            '<svg viewBox="0 0 12 8" aria-hidden="true"><path d="M1 1.5l5 5 5-5"/></svg></summary><div>' + "".join(map(a, rest)) + "</div></details>")


def langs(code, slug=""):
    return f'<nav class="langs" aria-label="{esc(UI[code]["pick"])}">{lang_links(code, lambda c: path(c, slug))}</nav>'


def cards(code, arts):
    return '<ul class="list">' + "".join(f'<li><a href="{path(code, a["slug"])}">{esc(a["T"])}</a><p>{esc(a["A"])}</p></li>' for a in arts) + "</ul>"


def end(code, *only):
    """Closing box. The start page offers both steps; an answer page offers the one its own call to action did not."""
    u = UI[code]
    ask = f"""<div><h2>{esc(u['ask'])}</h2><a class="btn" href="{WHATSAPP}">{esc(u['askb'])}</a></div>"""
    call = f"""<div><h2>{esc(u['call'])}</h2><a class="btn" href="{home(code)}#call">{esc(u['callb'])}</a></div>"""
    return '<div class="end">' + (ask + call if not only else ask if only[0] else call) + "</div>"


def byline(a):
    return f"{articles.day(a['updated'])} · {a['minutes']} min read"


def find(a):
    return esc(" ".join([a["title"], a.get("also", ""), a["short"], a["desc"], " ".join(a["heads"]), " ".join(q for q, _ in a["faq"]), articles.TOPICS[a["topic"]]]).lower())


def card(a):
    return f'<li data-find="{find(a)}"><a href="{path("en", a["slug"])}">{esc(a["title"])}</a><p>{esc(a["desc"])}</p><p class="by">{byline(a)}</p></li>'


def english_start(arts):
    u, lead = UI["en"], arts[articles.FIRST]
    chips = "".join(f'<a href="#{t}">{esc(n)}</a>' for t, n in articles.TOPICS.items())
    parts = "".join(f'<section class="topic" id="{t}"><h2>{esc(n)}</h2><ul class="list">' + "".join(card(a) for a in arts.values() if a["topic"] == t and a is not lead) + "</ul></section>" for t, n in articles.TOPICS.items())
    return f"""<div class="dark"><div class="in">{langs("en")}<div class="top"><div><h1>{esc(u['name'])}</h1><p>{esc(u['tag'])}</p><p>{esc(u['intro'])}</p>
<form class="find" role="search" action="/chai-break/" hidden><input type="search" name="q" aria-label="Search the articles" placeholder="Search: loan, GST, stock…"><button class="btn" style="border:0;cursor:pointer;font-family:inherit">Search</button></form></div>{CUP}</div></div></div>
<main><div class="in"><nav class="chips" aria-label="Topics">{chips}</nav>
<article class="lead" data-find="{find(lead)}"><a href="{path("en", lead["slug"])}" tabindex="-1" aria-hidden="true"><img src="/chai-break/img/{lead["slug"]}.png" width="1200" height="630" alt=""></a><div><h2><a href="{path("en", lead["slug"])}">{esc(lead["title"])}</a></h2><p>{esc(lead["short"])}</p><p class="by">{byline(lead)}</p></div></article>
{parts}<p class="none" hidden>Nothing found. <a href="{WHATSAPP}">Ask us on WhatsApp</a> and we may write about it.</p>{end("en")}</div></main>
<script src="/chai-break/calc.js?v=1" defer></script>"""


def english_article(a, arts, langs_in):
    u, slug = UI["en"], a["slug"]
    url = SITE + path("en", slug)
    toc = "<ul>" + "".join(f'<li><a href="#{articles.anchor(h)}">{esc(articles.plain(h))}</a></li>' for h in a["heads"]) + "</ul>"
    src = "".join(f'<li><a href="{esc(x)}">{esc(n)}</a></li>' for n, x in a["sources"])
    kind, text = a["cta"]
    href, label = (home("en") + "#call", u["callb"]) if kind == "call" else (WHATSAPP + "?text=" + quote(a["title"] + "\n" + url + "\n\n"), u["askb"])
    more = '<ul class="list">' + "".join(card(arts[s]) for s in a["related"]) + "</ul>"
    advice = "" if a["topic"] in ("software", "growth") and slug != "how-to-start-exporting" else " This is general information, not legal, tax or financial advice."
    return f"""<div class="dark"><div class="in">{langs("en", slug) if len(langs_in) > 1 else ""}<a class="back" href="{path("en")}">← {esc(u['all'])}</a><h1>{esc(a['title'])}</h1><p class="by"><a href="{path("en")}#{a["topic"]}">{articles.TOPICS[a["topic"]]}</a> · By <a href="{about("en")}">ownwAIre</a> · Updated <time datetime="{a["updated"]}">{articles.day(a["updated"])}</time> · {a["minutes"]} min read</p><p class="short">{esc(a['short'])}</p></div></div>
<main><div class="in two"><details class="toc small"><summary>On this page</summary>{toc}</details><nav class="toc" aria-label="On this page"><b>On this page</b>{toc}</nav>
<article class="txt">{a["body"]}
<aside class="cta"><p>{esc(text)}</p><a class="btn" href="{esc(href)}">{esc(label)}</a></aside>
<div class="src"><h2 style="margin-top:0">{esc(u['source'])}</h2><ul>{src}</ul></div>
<p class="meta">{esc(u['checked'])} {articles.day(a["updated"])}. {esc(u['ai'])} <a href="mailto:hello@ownwaire.com">{esc(u['tell'])}</a>.{advice}</p>
<div class="share"><a href="https://wa.me/?text={quote(a["title"] + " " + url)}">Share on WhatsApp</a><button type="button" data-copy="{url}" hidden>Copy link</button><span>You may quote this article with a link to this page.</span></div></article></div>
<div class="in"><section class="more"><h2>{esc(u['more'])}</h2>{more}</section>{end("en", kind == "call")}</div></main>
<script src="/chai-break/calc.js?v=1" defer></script>"""


def write_lists(arts):
    """The same list of articles for feed readers, AI tools and search: feed.xml, index.json, one .md per article, and a part of llms.txt."""
    rfc = lambda iso: format_datetime(datetime.fromisoformat(iso).replace(hour=4, tzinfo=timezone.utc))
    items = "".join(f"<item><title>{esc(a['title'])}</title><link>{SITE}{path('en', a['slug'])}</link><guid>{SITE}{path('en', a['slug'])}</guid><pubDate>{rfc(a['published'])}</pubDate><category>{esc(articles.TOPICS[a['topic']])}</category><description>{esc(a['short'])}</description></item>\n" for a in arts.values())
    (OUT / "feed.xml").write_text(f'<?xml version="1.0" encoding="UTF-8"?>\n<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel><title>Chai Break by ownwAIre</title><link>{SITE}/chai-break/</link><atom:link href="{SITE}/chai-break/feed.xml" rel="self" type="application/rss+xml"/><description>{esc(UI["en"]["intro"])}</description><language>en-IN</language>\n{items}</channel></rss>\n', "utf-8")
    (OUT / "index.json").write_text(json.dumps({"name": "Chai Break by ownwAIre", "about": UI["en"]["intro"], "articles": [
        {"question": a["title"], "answer": a["short"], "topic": articles.TOPICS[a["topic"]], "url": SITE + path("en", a["slug"]), "markdown": SITE + path("en", a["slug"]) + "index.md", "updated": a["updated"],
         "also_answers": [q for q, _ in a["faq"]], "sources": [x for _, x in a["sources"]]} for a in arts.values()]}, ensure_ascii=False, indent=1) + "\n", "utf-8")
    for a in arts.values():
        (OUT / a["slug"] / "index.md").write_text(articles.markdown(a, SITE), "utf-8")
    f = ROOT / "website/llms.txt"
    part = "## Chai Break articles\n\nEach link is the article as Markdown, with its sources. The web page is the same address without index.md. All questions and short answers in one file: " + f"[index.json]({SITE}/chai-break/index.json)\n\n" + "\n".join(f"- [{a['title']}]({SITE}{path('en', a['slug'])}index.md): {a['desc']}" for a in arts.values()) + "\n\n"
    text, n = re.subn(r"## Chai Break articles\n.*?(?=^## )", lambda m: part, f.read_text("utf-8"), flags=re.S | re.M)
    assert n == 1, 'llms.txt needs one "## Chai Break articles" part with another part after it'
    f.write_text(text, "utf-8")


def main():
    arts_en = articles.load()
    data = {c: load(c) for c in UI if c != "en"}
    model = data["hi"]  # the short answers must have the same shape in every language
    order = [a["slug"] for a in model]
    assert set(order) <= set(arts_en), "a short answer has no full article in English"
    for c, arts in data.items():
        assert [a["slug"] for a in arts] == order, f"{c}: answers differ from Hindi"
        for a, e in zip(arts, model):
            assert all(k in a for k in "TAHN") and len(a["items"]) == len(e["items"]) and a["S"] == e["S"], f"{c}/{a['slug']} is incomplete"
            assert a.get("C") and a["C"][0] == e["C"][0], f"{c}/{a['slug']} needs a call to action (C:)"
            assert a["S"] and all(len(x) == 2 and x[1].startswith("https://") for x in a["S"]), f"{c}/{a['slug']} needs at least one source link (S:)"
    shutil.rmtree(OUT, ignore_errors=True)
    OUT.mkdir(parents=True)
    (OUT / "style.css").write_text(CSS, "utf-8")
    shutil.copy(ROOT / "blog/calc.js", OUT / "calc.js")
    shutil.copytree(ROOT / "blog/img", OUT / "img")
    org = {"@type": "Organization", "@id": SITE + "/#organization", "name": "ownwAIre", "url": SITE + "/", "logo": SITE + "/icon.png"}

    def write(code, slug, text):
        f = ROOT / "website" / path(code, slug).strip("/") / "index.html"
        f.parent.mkdir(parents=True, exist_ok=True)
        f.write_text(text, "utf-8")

    crumb = lambda *x: {"@type": "BreadcrumbList", "itemListElement": [{"@type": "ListItem", "position": i, "name": n, "item": SITE + p} for i, (n, p) in enumerate(x, 1)]}
    blog = {"@type": "Blog", "@id": SITE + "/chai-break/#blog", "name": "Chai Break", "url": SITE + "/chai-break/"}
    u = UI["en"]
    ld = {"@context": "https://schema.org", "@graph": [{**blog, "description": u["intro"], "inLanguage": "en", "publisher": org,
          "blogPost": [{"@type": "BlogPosting", "headline": a["title"], "description": a["short"], "url": SITE + path("en", s), "dateModified": a["updated"]} for s, a in arts_en.items()]},
          {"@type": "WebSite", "@id": SITE + "/#website", "url": SITE + "/", "name": "ownwAIre", "potentialAction": {"@type": "SearchAction", "target": {"@type": "EntryPoint", "urlTemplate": SITE + "/chai-break/?q={search_term_string}"}, "query-input": "required name=search_term_string"}}]}
    write("en", "", page("en", "", "Chai Break: guides for business owners in India | ownwAIre", u["intro"], ld, english_start(arts_en)))
    for s, a in arts_en.items():
        where, url = list(UI) if s in order else ["en"], SITE + path("en", s)
        assert (OUT / "img" / f"{s}.png").exists(), f"no picture for {s}: run node blog/cards.cjs"
        ld = {"@context": "https://schema.org", "@graph": [
            {"@type": "BlogPosting", "@id": url + "#article", "headline": a["title"], "description": a["desc"], "abstract": a["short"], "inLanguage": "en", "url": url, "mainEntityOfPage": url, "datePublished": a["published"], "dateModified": a["updated"],
             "image": f"{SITE}/chai-break/img/{s}.png", "author": org, "publisher": org, "isPartOf": blog, "articleSection": articles.TOPICS[a["topic"]], "wordCount": a["words"], "citation": [x for _, x in a["sources"]]},
            crumb(("Home", "/"), ("Chai Break", "/chai-break/"), (a["title"], path("en", s))),
            {"@type": "FAQPage", "@id": url + "#questions", "mainEntity": [{"@type": "Question", "name": q, "acceptedAnswer": {"@type": "Answer", "text": t}} for q, t in a["faq"]]}]}
        head = f'<meta property="article:published_time" content="{a["published"]}">\n<meta property="article:modified_time" content="{a["updated"]}">\n<link rel="alternate" type="text/markdown" href="{url}index.md">\n'
        write("en", s, page("en", s, f"{a['title']} | Chai Break", a["desc"], ld, english_article(a, arts_en, where), ' class="art"', where, head, f"/chai-break/img/{s}.png"))
    write_lists(arts_en)

    for c, arts in data.items():
        u = UI[c]
        only = "".join(f'<li lang="en"><a href="{path("en", s)}" hreflang="en">{esc(a["title"])}</a></li>' for s, a in arts_en.items() if s not in order)
        ld = {"@context": "https://schema.org", "@type": "Blog", "name": u["name"], "description": u["intro"], "url": SITE + path(c), "inLanguage": c, "publisher": org,
              "blogPost": [{"@type": "BlogPosting", "headline": a["T"], "url": SITE + path(c, a["slug"])} for a in arts]}
        body = f"""<div class="dark"><div class="in">{langs(c)}<div class="top"><div><h1>{esc(u['name'])}</h1><p>{esc(u['tag'])}</p><p>{esc(u['intro'])}</p></div>{CUP}</div></div></div>
<main><div class="in">{cards(c, arts)}<section class="enlist"><h2>{esc(u["english"])}</h2><ul class="list">{only}</ul></section>{end(c)}</div></main>"""
        write(c, "", page(c, "", f"{u['name']} | ownwAIre", f"{u['tag']} {u['intro']}", ld, body))
        for i, a in enumerate(arts):
            ld = {"@context": "https://schema.org", "@type": "BlogPosting", "headline": a["T"], "description": a["A"], "inLanguage": c, "url": SITE + path(c, a["slug"]), "mainEntityOfPage": SITE + path(c, a["slug"]),
                  "datePublished": PUBLISHED, "dateModified": CHECKED, "image": SITE + "/icon.png", "author": org, "publisher": org, "isPartOf": {"@type": "Blog", "name": u["name"], "url": SITE + path(c)}}
            ld["citation"] = [x[1] for x in a["S"]]
            src = "".join(f'<li><a href="{esc(x[1])}" lang="en">{esc(x[0])}</a></li>' for x in a["S"])
            kind, text = a["C"]
            href, label = (home(c) + "#call", u["callb"]) if kind == "call" else (WHATSAPP + "?text=" + quote(a["T"] + "\n" + SITE + path(c, a["slug"]) + "\n\n"), u["askb"])
            cta = f'<aside class="cta"><p>{esc(text)}</p><a class="btn" href="{esc(href)}">{esc(label)}</a></aside>'
            more = [arts[(i + k) % len(arts)] for k in (1, 2)]
            body = f"""<div class="dark"><div class="in">{langs(c, a['slug'])}<a class="back" href="{path(c)}">← {esc(u['all'])}</a><h1>{esc(a['T'])}</h1><p class="short">{esc(a['A'])}</p></div></div>
<main><div class="in"><article class="body"><h2>{esc(a['H'])}</h2><ul class="pts">{''.join(f'<li>{esc(x)}</li>' for x in a['items'])}</ul><p class="note">{esc(a['N'])}</p><a class="fullart" href="{path('en', a['slug'])}" hreflang="en">{esc(u['full'])} →</a>{cta}
<div class="src"><h2>{esc(u['source'])}</h2><ul>{src}</ul></div>
<p class="meta">{esc(u['checked'])} {esc(u['date'])}. {esc(u['ai'])} <a href="mailto:hello@ownwaire.com">{esc(u['tell'])}</a></p></article>
<section class="more"><h2>{esc(u['more'])}</h2>{cards(c, more)}</section>{end(c, kind == "call")}</div></main>"""
            write(c, a["slug"], page(c, a["slug"], f"{a['T']} | {u['name']}", a["A"], ld, body, ' class="art"'))

    rows = [f"  <url><loc>{SITE}{p}</loc><lastmod>2026-12-27</lastmod></url>" for p in ("/careers/", "/privacy.html")]
    for f in (home, about):
        alts = "".join(f'<xhtml:link rel="alternate" hreflang="{k}" href="{SITE}{f(k)}"/>' for k in UI)
        rows += [f"  <url><loc>{SITE}{f(c)}</loc><lastmod>{UPDATED}</lastmod>{alts}</url>" for c in UI]
    for s, a in arts_en.items():
        if s not in order:
            rows.append(f"  <url><loc>{SITE}{path('en', s)}</loc><lastmod>{a['updated']}</lastmod></url>")
    for slug in [""] + order:
        alts = "".join(f'<xhtml:link rel="alternate" hreflang="{k}" href="{SITE}{path(k, slug)}"/>' for k in UI)
        rows += [f"  <url><loc>{SITE}{path(c, slug)}</loc><lastmod>{LISTED if not slug else arts_en[slug]['updated'] if c == 'en' else LISTED}</lastmod>{alts}</url>" for c in UI]
    (ROOT / "website/sitemap.xml").write_text('<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">\n' + "\n".join(rows) + "\n</urlset>\n", "utf-8")
    print(len(arts_en), "English articles,", len(data), "other languages with", len(order), "short answers,", sum(1 for _ in OUT.rglob("index.html")), "pages")


if __name__ == "__main__":
    main()
