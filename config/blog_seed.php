<?php
/**
 * Starter blog articles (inserted once per BLOG_SEED_VERSION by blogSeedSync()
 * in config/seo.php). Each post is inserted only if its slug does not exist, so
 * anything the admin edits or deletes later is never overwritten or re-added
 * within the same version. {BASE} = site URL, {SITE} = site name.
 *
 * Facts are kept to stable, well-established rules; fees and amounts that
 * change often are deliberately left out and readers are pointed to the
 * official source / their accountant.
 */
function blogSeedPosts(): array {
    return [

    // ------------------------------------------------------------------ 1
    ['slug' => 'kot-full-form-in-restaurant', 'cat' => 'guides',
     'title' => 'KOT Full Form in Restaurant: Meaning, Format & How It Works',
     'excerpt' => 'KOT means Kitchen Order Ticket. See what a KOT contains, how it moves from the waiter to the kitchen, KOT vs bill, and how digital KOT works.',
     'tags' => 'KOT, kitchen order ticket, restaurant operations',
     'content' => <<<'HTML'
<p><strong>KOT full form is Kitchen Order Ticket.</strong> It is the small slip (or screen entry) that tells the kitchen exactly what to cook, for which table, and with what special instructions. Every organised restaurant, café, dhaba and cloud kitchen runs on KOTs.</p>
<h2>What does a KOT contain?</h2>
<ul>
<li><strong>KOT number</strong> and date/time</li>
<li><strong>Table number</strong> or order type (dine-in, takeaway, delivery)</li>
<li><strong>Items and quantity</strong> — for example “2 × Paneer Tikka”</li>
<li><strong>Notes</strong> — “less spicy”, “no onion”, “Jain”</li>
<li><strong>Waiter / captain name</strong></li>
</ul>
<p>A KOT has <em>no prices</em>. Prices are on the bill. The KOT is only for the kitchen.</p>
<h2>How a KOT moves in a restaurant</h2>
<ol>
<li>The guest orders — to a waiter, or directly by scanning a QR code menu.</li>
<li>A KOT is created and reaches the kitchen (printed slip or kitchen screen).</li>
<li>The kitchen prepares the items and marks the KOT ready.</li>
<li>The food is served. When the guest finishes, all KOTs of that table are added into one bill.</li>
</ol>
<h2>KOT vs Bill vs BOT</h2>
<ul>
<li><strong>KOT</strong> — Kitchen Order Ticket: what to cook. No prices.</li>
<li><strong>BOT</strong> — Bar Order Ticket: the same thing for the bar.</li>
<li><strong>Bill / Invoice</strong> — what the guest pays, with prices and taxes.</li>
</ul>
<h2>Why KOT matters</h2>
<p>Without KOTs, orders are shouted to the kitchen and items get missed, repeated or served to the wrong table. A KOT gives you a written record of every order: fewer mistakes, faster service, and you can match KOTs with bills to stop leakage.</p>
<h2>Paper KOT vs digital KOT</h2>
<p>In a paper system the waiter writes the KOT by hand and walks it to the kitchen. In a digital system the order goes to the kitchen the moment it is placed — it prints on a thermal printer or shows on a kitchen display screen (KDS), with a sound alert. The kitchen taps <em>Accept → Preparing → Ready</em>, and the waiter sees the status.</p>
<p>With <a href="{BASE}/">{SITE}</a>, guests scan a QR code at the table, the order becomes a KOT automatically, and it can print in the kitchen without anyone pressing a button. <a href="{BASE}/signup.php">Try it free for 7 days</a>.</p>
<h2>Quick FAQ</h2>
<p><strong>Is KOT a legal document?</strong> No. It is an internal slip. The tax invoice (bill) is the legal document.</p>
<p><strong>Can one table have many KOTs?</strong> Yes. Every new round of ordering creates a new KOT; all are merged in the final bill.</p>
HTML],

    // ------------------------------------------------------------------ 2
    ['slug' => 'how-to-create-qr-code-menu-for-restaurant', 'cat' => 'guides',
     'title' => 'How to Create a QR Code Menu for Your Restaurant (5 Simple Steps)',
     'excerpt' => 'A step-by-step guide to making a QR code menu: choose the type, add items and prices, generate the QR, print standees and keep it updated.',
     'tags' => 'QR code menu, digital menu, how to',
     'content' => <<<'HTML'
<p>A QR code menu lets guests scan a code on the table and see your menu on their own phone — no app, no printing cost every time a price changes. Here is how to make one properly.</p>
<h2>Step 1: Decide which type of QR menu you need</h2>
<ul>
<li><strong>PDF / image menu:</strong> a QR that opens a photo or PDF of your menu. Free and quick, but hard to read on a phone and you must make a new file for every change. You can make this with our <a href="{BASE}/free-qr-code-generator">free QR code generator</a>.</li>
<li><strong>Digital menu:</strong> a mobile page with categories, photos, veg / non-veg marks and prices. You edit a price once and every table shows it instantly. Guests can also order from it.</li>
</ul>
<h2>Step 2: Add your menu</h2>
<p>List categories first (Starters, Main Course, Breads, Beverages), then items with price, a short description and a photo if you have one. Tools like {SITE} can read a photo of your printed menu with AI and fill in the items for you, so a 100-item menu takes minutes, not hours.</p>
<h2>Step 3: Generate the QR code</h2>
<p>Create one QR for the whole restaurant, or <strong>one QR per table</strong>. Table-wise QR codes are better: when a guest orders, you already know the table number.</p>
<h2>Step 4: Print and place it</h2>
<ul>
<li>Use a table standee or sticker at least 3–4 cm wide so every phone can scan it.</li>
<li>Write a clear line: “Scan to see menu &amp; order”.</li>
<li>Keep one QR at the entrance and on the counter too.</li>
</ul>
<h2>Step 5: Keep it updated</h2>
<p>Mark sold-out items as unavailable, change prices when needed, and add seasonal specials. This is the biggest advantage over a printed menu.</p>
<h2>Common mistakes</h2>
<ul>
<li>QR printed too small or on a glossy surface that reflects light.</li>
<li>Menu opens a heavy PDF that takes long to load on slow internet.</li>
<li>No photos and no descriptions — guests order less.</li>
</ul>
<p>Want it ready today? <a href="{BASE}/signup.php">Create your digital QR menu free</a> — upload a menu photo and get your QR standee in minutes.</p>
HTML],

    // ------------------------------------------------------------------ 3
    ['slug' => 'gst-on-restaurant-food-bill-india', 'cat' => 'business',
     'title' => 'GST on Restaurant Bills in India: 5% or 18%? A Simple Guide',
     'excerpt' => 'When a restaurant charges 5% GST and when 18%, GST on takeaway and delivery, the composition scheme, and whether service charge is compulsory.',
     'tags' => 'GST, restaurant bill, tax',
     'content' => <<<'HTML'
<p>Most guests see “CGST 2.5% + SGST 2.5%” on a restaurant bill and wonder if it is correct. Here is the simple picture. <em>(General information only — please confirm your own case with your CA.)</em></p>
<h2>5% GST — most restaurants</h2>
<p>Standalone restaurants, cafés, dhabas, sweet shops serving food, takeaway counters and cloud kitchens charge <strong>5% GST (2.5% CGST + 2.5% SGST)</strong>. At this rate the restaurant <strong>cannot claim input tax credit</strong> on its purchases. It does not matter whether the restaurant is AC or non-AC.</p>
<h2>18% GST — restaurants inside higher-tariff hotels</h2>
<p>A restaurant located in a hotel that falls under “specified premises” (hotels with room value above the limit set in the GST rules) charges <strong>18% GST</strong> and can claim input tax credit.</p>
<h2>Takeaway and delivery</h2>
<p>Takeaway food is taxed like the restaurant itself, normally 5%. For orders placed through food-delivery apps, the app collects and pays the GST on the restaurant service.</p>
<h2>Composition scheme</h2>
<p>Small restaurants within the turnover limit can choose the composition scheme. They pay tax at a flat rate on turnover from their own pocket and <strong>cannot charge GST to the customer</strong> or show it on the bill. The bill must say “composition taxable person”.</p>
<h2>What GST is not charged on</h2>
<p>Alcohol for human consumption is outside GST and attracts state taxes instead, so it is billed separately.</p>
<h2>Is service charge compulsory?</h2>
<p>Service charge is not a tax and does not go to the government. Consumer-protection guidelines say it should not be added to the bill automatically or forced on the guest. If a restaurant does add it by the guest’s choice, GST applies on that amount too.</p>
<h2>How to check a bill</h2>
<ul>
<li>The restaurant’s <strong>GSTIN</strong> should be printed on the bill.</li>
<li>GST should be calculated on the food value, split into CGST and SGST.</li>
<li>No GSTIN on the bill? Then GST should not be charged.</li>
</ul>
<p>For restaurant owners: a digital billing system that prints GSTIN, CGST and SGST correctly on every bill saves trouble later. <a href="{BASE}/signup.php">{SITE}</a> does this automatically from your settings.</p>
HTML],

    // ------------------------------------------------------------------ 4
    ['slug' => 'licences-required-to-open-restaurant-in-india', 'cat' => 'business',
     'title' => 'Licences Required to Open a Restaurant in India: Complete Checklist',
     'excerpt' => 'FSSAI, GST, Shop & Establishment, trade/health licence, fire NOC and more — the checklist every new restaurant or café owner needs.',
     'tags' => 'restaurant licence, FSSAI, start a restaurant',
     'content' => <<<'HTML'
<p>Opening a restaurant or café? Get the paperwork right before you spend on interiors. Rules differ a little by state and city, so use this as a checklist and confirm locally.</p>
<h2>1. FSSAI registration / licence (compulsory)</h2>
<p>Every food business needs it. There are three levels, based on annual turnover:</p>
<ul>
<li><strong>Basic registration</strong> — small businesses up to ₹12 lakh a year</li>
<li><strong>State licence</strong> — above ₹12 lakh and up to ₹20 crore</li>
<li><strong>Central licence</strong> — above ₹20 crore, or operating in several states</li>
</ul>
<p>The 14-digit FSSAI number must be displayed at the premises and printed on bills and menus. Apply on the official FoSCoS portal.</p>
<h2>2. GST registration</h2>
<p>Needed once your turnover crosses the threshold for your state, and required from day one if you sell through food-delivery apps or want to bill with GST. See our <a href="{BASE}/blog/gst-on-restaurant-food-bill-india">GST guide for restaurants</a>.</p>
<h2>3. Shop &amp; Establishment registration</h2>
<p>Registered with your state labour department; covers working hours, staff and holidays.</p>
<h2>4. Trade / health licence</h2>
<p>Issued by the municipal corporation or local body to confirm the place is fit for a food business.</p>
<h2>5. Fire safety NOC</h2>
<p>From the fire department, depending on the size and seating of your premises.</p>
<h2>6. Depending on your business</h2>
<ul>
<li><strong>Eating-house licence</strong> — required by the police in some cities.</li>
<li><strong>Liquor licence</strong> — if you serve alcohol (state excise department).</li>
<li><strong>Music licence</strong> — if you play recorded music.</li>
<li><strong>Signage licence</strong> — for your board, from the local body.</li>
<li><strong>Pollution / environment consent</strong> — for larger kitchens in some states.</li>
</ul>
<h2>Practical order to follow</h2>
<ol>
<li>Finalise the premises and rent agreement (most licences need address proof).</li>
<li>Register the business (proprietorship, partnership or company) and open a bank account.</li>
<li>Apply for FSSAI, Shop &amp; Establishment and trade/health licence.</li>
<li>Apply for GST if required, then fire NOC and any special licences.</li>
</ol>
<p>Once the licences are in place, set up your menu and ordering the modern way — <a href="{BASE}/signup.php">create a free QR code menu</a> and show your FSSAI number on it.</p>
HTML],

    // ------------------------------------------------------------------ 5
    ['slug' => 'menu-design-tips-to-increase-restaurant-sales', 'cat' => 'guides',
     'title' => '10 Menu Design Tips That Increase Restaurant Sales',
     'excerpt' => 'Simple menu-engineering ideas — item placement, photos, descriptions, pricing and combos — that help guests order more.',
     'tags' => 'menu design, menu engineering, restaurant sales',
     'content' => <<<'HTML'
<p>Your menu is your best salesperson. Small changes in how it is arranged can raise the average bill without raising prices.</p>
<ol>
<li><strong>Keep it short.</strong> Too many items confuse guests and slow the kitchen. Remove dishes that rarely sell.</li>
<li><strong>Put your best items first.</strong> Guests notice the first and last items of each section most. Place high-profit favourites there.</li>
<li><strong>Use good photos — for a few items.</strong> A real photo of a signature dish sells it. On a digital menu you can add a photo to every item without clutter.</li>
<li><strong>Write short, tasty descriptions.</strong> “Paneer tikka” is plain. “Charcoal-grilled paneer with mint chutney” sells.</li>
<li><strong>Mark veg / non-veg / Jain clearly.</strong> It builds trust and speeds up ordering.</li>
<li><strong>Highlight bestsellers and chef’s specials.</strong> A small “Bestseller” tag guides undecided guests.</li>
<li><strong>Offer combos and add-ons.</strong> “Add a cold drink for ₹40” or a thali combo raises the bill easily.</li>
<li><strong>Do not line up prices in a column.</strong> When prices sit in a neat column, guests compare only prices. Keep the price next to the description.</li>
<li><strong>Use sizes smartly.</strong> Half / Full or Regular / Large options let guests upgrade.</li>
<li><strong>Update it often.</strong> Remove sold-out items for the day and add seasonal specials. Old menus with struck-out prices look careless.</li>
</ol>
<h2>Why a digital menu makes this easier</h2>
<p>On a printed menu, every experiment costs a reprint. On a digital QR menu you can change the order of items, add a bestseller tag, test a combo or update a price in seconds — and see in your reports which items sell most.</p>
<p><a href="{BASE}/signup.php">Build your digital menu free</a> and try these ideas this week. Not ready yet? Start with a simple QR from our <a href="{BASE}/free-qr-code-generator">free QR code generator</a>.</p>
HTML],

    // ------------------------------------------------------------------ 6
    ['slug' => 'how-to-start-cloud-kitchen-in-india', 'cat' => 'business',
     'title' => 'How to Start a Cloud Kitchen in India: Step-by-Step Guide',
     'excerpt' => 'What a cloud kitchen is, the licences and equipment you need, how to choose a menu and location, and how to get direct orders without commission.',
     'tags' => 'cloud kitchen, food business, start a restaurant',
     'content' => <<<'HTML'
<p>A cloud kitchen (also called a ghost or dark kitchen) cooks food only for delivery and takeaway — there is no dining area. Rent and staff costs are lower, so it is the easiest way to start a food business.</p>
<h2>Step 1: Choose a focused menu</h2>
<p>Pick food that travels well: biryani, rolls, pizza, thali, Chinese, burgers, desserts. Start with 15–25 items. A focused menu means less wastage and faster cooking.</p>
<h2>Step 2: Find the right location</h2>
<p>You do not need a main-road shop. You need to be <strong>close to your customers</strong> — offices, hostels, residential areas — because delivery time and delivery distance decide your orders.</p>
<h2>Step 3: Get the licences</h2>
<p>FSSAI registration or licence is compulsory, along with Shop &amp; Establishment, a trade/health licence and GST where applicable. See the full <a href="{BASE}/blog/licences-required-to-open-restaurant-in-india">restaurant licence checklist</a>.</p>
<h2>Step 4: Set up the kitchen</h2>
<ul>
<li>Burners / oven as per your menu, exhaust, fridge and freezer</li>
<li>Stainless-steel work tables and storage</li>
<li>Good packaging — leak-proof, branded if possible</li>
<li>A phone or tablet and a small printer for order slips (KOT)</li>
</ul>
<h2>Step 5: Decide where orders will come from</h2>
<p>Delivery apps bring volume but charge commission on every order. Build your <strong>own direct channel</strong> from day one: a digital menu link and QR code that you share on WhatsApp, Instagram, Google Business Profile and on a flyer inside every parcel. Repeat customers can then order directly from you.</p>
<h2>Step 6: Control costs</h2>
<ul>
<li>Track food cost per dish and keep it within your target.</li>
<li>Check daily which items sell and which do not.</li>
<li>Reduce packaging and delivery cost with combos and minimum-order offers.</li>
</ul>
<h2>Step 7: Bring customers back</h2>
<p>Put a QR in every parcel that opens your menu, offer a coupon on the next order, and collect feedback. A happy repeat customer costs nothing to acquire.</p>
<p><a href="{BASE}/qr-menu-for/cloud-kitchen">See how {SITE} works for cloud kitchens</a> or <a href="{BASE}/signup.php">start free</a>.</p>
HTML],

    // ------------------------------------------------------------------ 7
    ['slug' => 'digital-menu-vs-printed-menu', 'cat' => 'guides',
     'title' => 'Digital Menu vs Printed Menu: Which Is Better for Your Restaurant?',
     'excerpt' => 'An honest comparison of QR code digital menus and printed menu cards — cost, updates, guest experience, ordering and when to keep both.',
     'tags' => 'digital menu, printed menu, comparison',
     'content' => <<<'HTML'
<p>Should you move to a QR code menu or keep your printed menu cards? Here is a straight comparison.</p>
<h2>Cost</h2>
<p><strong>Printed:</strong> design and printing every time prices or items change, plus replacements for torn or stained cards. <strong>Digital:</strong> a small yearly plan and a one-time QR standee; changes cost nothing.</p>
<h2>Updating prices and items</h2>
<p><strong>Printed:</strong> stickers over old prices or a full reprint. <strong>Digital:</strong> edit once on your phone and every table shows the new price immediately. Sold-out items can be hidden for the day.</p>
<h2>Guest experience</h2>
<p><strong>Printed:</strong> familiar, works for every guest, but limited space for photos. <strong>Digital:</strong> photos for every dish, veg / Jain filters, more than one language, and nobody waits for a menu card on a busy day. Some older guests still prefer paper.</p>
<h2>Ordering and service</h2>
<p><strong>Printed:</strong> a waiter must take every order. <strong>Digital:</strong> guests can order from the table; the order reaches the kitchen as a KOT. Waiters spend time serving instead of writing.</p>
<h2>Knowing your business</h2>
<p><strong>Printed:</strong> no data. <strong>Digital:</strong> you see how many people opened the menu, top-selling items and busy hours.</p>
<h2>Hygiene</h2>
<p>A menu card passes through hundreds of hands a week. A QR code is contactless.</p>
<h2>When a printed menu still makes sense</h2>
<ul>
<li>Guests who are not comfortable with smartphones</li>
<li>Places with very poor mobile network</li>
<li>As a backup at the counter</li>
</ul>
<h2>The practical answer</h2>
<p>Use a digital QR menu as your main menu and keep two or three printed cards as backup. You save on reprints, serve faster and always show the correct prices.</p>
<p><a href="{BASE}/signup.php">Create your digital menu free</a> — or read <a href="{BASE}/blog/how-to-create-qr-code-menu-for-restaurant">how to create a QR code menu in 5 steps</a>.</p>
HTML],

    // ------------------------------------------------------------------ 8
    ['slug' => 'how-to-take-restaurant-orders-on-whatsapp', 'cat' => 'guides',
     'title' => 'How to Take Restaurant Orders on WhatsApp (Without Paying Commission)',
     'excerpt' => 'Set up WhatsApp Business, share a menu link or QR, confirm orders quickly and keep customers coming back — a practical guide for small restaurants.',
     'tags' => 'WhatsApp orders, direct orders, restaurant marketing',
     'content' => <<<'HTML'
<p>Your regular customers already use WhatsApp all day. Taking orders there is free, personal and keeps the full bill amount with you.</p>
<h2>1. Use the WhatsApp Business app</h2>
<p>It is free. Add your restaurant name, address, timings and a short description. Set a <strong>greeting message</strong> and <strong>away message</strong> so customers always get a reply.</p>
<h2>2. Share a menu that is easy to read</h2>
<p>Photos of a printed menu are hard to read and go out of date. Share a <strong>digital menu link</strong> instead — it opens in the browser with categories, photos and current prices. Pin the link in your business profile and status.</p>
<h2>3. Make ordering one tap</h2>
<ul>
<li>Create a “click to chat” link or QR that opens a WhatsApp chat with your number.</li>
<li>Print it on parcels, bills, visiting cards and your shop board.</li>
<li>Add the link to your Google Business Profile and Instagram bio.</li>
</ul>
<h2>4. Confirm every order clearly</h2>
<p>Reply with the items, total amount, delivery time and payment option (UPI / cash). Save quick replies for common messages such as “Order confirmed”, “Out for delivery”, and your UPI details.</p>
<h2>5. Send updates automatically</h2>
<p>With an ordering system, the customer gets an automatic WhatsApp message when the order is ready and a link to the bill after payment — no typing needed during rush hours.</p>
<h2>6. Bring customers back</h2>
<ul>
<li>Share today’s special on your WhatsApp status.</li>
<li>Give a small coupon for the next direct order.</li>
<li>Do not spam — message only customers who ordered from you, and not too often.</li>
</ul>
<h2>Direct orders vs delivery apps</h2>
<p>Delivery apps are good for finding new customers. Direct orders are better for regulars: no commission and you own the relationship. Use both.</p>
<p><a href="{BASE}/signup.php">{SITE}</a> gives you a digital menu link, QR codes and automatic WhatsApp order alerts in one place. Start with a 7-day free trial.</p>
HTML],

    // ------------------------------------------------------------------ 9 (Hindi)
    ['slug' => 'qr-code-menu-kaise-banaye', 'cat' => 'hindi-gujarati',
     'title' => 'QR कोड मेनू कैसे बनाएं? रेस्टोरेंट के लिए आसान तरीका',
     'excerpt' => 'अपने रेस्टोरेंट, कैफे या ढाबे के लिए QR कोड मेनू बनाने का आसान तरीका — 5 स्टेप में, बिना किसी ऐप के।',
     'tags' => 'QR code menu, digital menu, Hindi',
     'content' => <<<'HTML'
<p>QR कोड मेनू में ग्राहक टेबल पर लगा QR कोड अपने मोबाइल से स्कैन करता है और आपका पूरा मेनू फोटो और दाम के साथ देख लेता है। कोई ऐप डाउनलोड नहीं करना पड़ता और दाम बदलने पर दोबारा मेनू छपवाने का खर्च भी नहीं होता।</p>
<h2>QR कोड मेनू के फायदे</h2>
<ul>
<li>मेनू कार्ड छपवाने का खर्च बचता है</li>
<li>दाम या आइटम तुरंत बदल सकते हैं</li>
<li>हर आइटम की फोटो दिखा सकते हैं</li>
<li>ग्राहक टेबल से ही ऑर्डर कर सकता है, ऑर्डर सीधे किचन में पहुँचता है (KOT)</li>
<li>साफ-सुथरा और contactless</li>
</ul>
<h2>QR कोड मेनू बनाने के 5 स्टेप</h2>
<ol>
<li><strong>अकाउंट बनाएं:</strong> <a href="{BASE}/signup.php">{SITE} पर फ्री साइन अप</a> करें — रेस्टोरेंट का नाम और मोबाइल नंबर डालें।</li>
<li><strong>मेनू डालें:</strong> अपने पुराने मेनू कार्ड की फोटो अपलोड करें। AI उसे पढ़कर सारे आइटम और दाम अपने आप भर देता है। चाहें तो खुद भी जोड़ सकते हैं।</li>
<li><strong>लोगो और रंग चुनें:</strong> अपना लोगो लगाएं और डिज़ाइन चुनें।</li>
<li><strong>QR कोड डाउनलोड करें:</strong> पूरे रेस्टोरेंट का एक QR या हर टेबल का अलग QR बनाएं और स्टैंडी प्रिंट करवाएं।</li>
<li><strong>टेबल पर लगाएं:</strong> हर टेबल और काउंटर पर QR रखें। साथ में लिखें — “मेनू देखने के लिए स्कैन करें”।</li>
</ol>
<h2>ध्यान रखने वाली बातें</h2>
<ul>
<li>QR कम से कम 3–4 सेमी चौड़ा छापें ताकि आसानी से स्कैन हो।</li>
<li>जो आइटम खत्म हो जाए उसे उसी दिन “उपलब्ध नहीं” कर दें।</li>
<li>बुज़ुर्ग ग्राहकों के लिए 2–3 छपे हुए मेनू कार्ड भी रखें।</li>
</ul>
<h2>सिर्फ PDF मेनू का QR चाहिए?</h2>
<p>अगर आप अभी सिर्फ अपने PDF या फोटो मेनू का QR बनाना चाहते हैं तो हमारा <a href="{BASE}/free-qr-code-generator">फ्री QR कोड जनरेटर</a> इस्तेमाल करें।</p>
<p>पूरा डिजिटल मेनू और ऑनलाइन ऑर्डर चाहिए? <a href="{BASE}/signup.php">7 दिन फ्री ट्रायल शुरू करें</a>।</p>
HTML],

    // ------------------------------------------------------------------ 10 (Gujarati)
    ['slug' => 'qr-code-menu-kevi-rite-banavvu', 'cat' => 'hindi-gujarati',
     'title' => 'રેસ્ટોરન્ટ માટે QR કોડ મેનુ કેવી રીતે બનાવવું? સરળ રીત',
     'excerpt' => 'તમારી હોટલ, રેસ્ટોરન્ટ કે કાફે માટે QR કોડ મેનુ બનાવવાની સરળ રીત — 5 સ્ટેપમાં, કોઈ એપ વગર.',
     'tags' => 'QR code menu, digital menu, Gujarati',
     'content' => <<<'HTML'
<p>QR કોડ મેનુમાં ગ્રાહક ટેબલ પર મૂકેલો QR કોડ પોતાના મોબાઈલથી સ્કેન કરે છે અને તમારું આખું મેનુ ફોટા અને ભાવ સાથે જોઈ શકે છે. કોઈ એપ ડાઉનલોડ કરવી પડતી નથી, અને ભાવ બદલાય ત્યારે ફરી મેનુ છપાવવાનો ખર્ચ પણ થતો નથી.</p>
<h2>QR કોડ મેનુના ફાયદા</h2>
<ul>
<li>મેનુ કાર્ડ છપાવવાનો ખર્ચ બચે છે</li>
<li>ભાવ કે આઇટમ તરત બદલી શકાય છે</li>
<li>દરેક આઇટમનો ફોટો બતાવી શકાય છે</li>
<li>ગ્રાહક ટેબલ પરથી જ ઓર્ડર કરી શકે છે અને ઓર્ડર સીધો રસોડામાં પહોંચે છે (KOT)</li>
<li>ગુજરાતી અને અંગ્રેજી બંને ભાષામાં મેનુ</li>
</ul>
<h2>QR કોડ મેનુ બનાવવાના 5 સ્ટેપ</h2>
<ol>
<li><strong>એકાઉન્ટ બનાવો:</strong> <a href="{BASE}/signup.php">{SITE} પર ફ્રી સાઇન અપ</a> કરો — રેસ્ટોરન્ટનું નામ અને મોબાઈલ નંબર નાખો.</li>
<li><strong>મેનુ ઉમેરો:</strong> તમારા જૂના મેનુ કાર્ડનો ફોટો અપલોડ કરો. AI તેને વાંચીને બધી આઇટમ અને ભાવ આપોઆપ ભરી દે છે. જાતે પણ ઉમેરી શકો છો.</li>
<li><strong>લોગો અને કલર પસંદ કરો:</strong> તમારો લોગો મૂકો અને ડિઝાઇન પસંદ કરો.</li>
<li><strong>QR કોડ ડાઉનલોડ કરો:</strong> આખા રેસ્ટોરન્ટનો એક QR અથવા દરેક ટેબલનો અલગ QR બનાવો અને સ્ટેન્ડી પ્રિન્ટ કરાવો.</li>
<li><strong>ટેબલ પર મૂકો:</strong> દરેક ટેબલ અને કાઉન્ટર પર QR મૂકો. સાથે લખો — “મેનુ જોવા સ્કેન કરો”.</li>
</ol>
<h2>ધ્યાનમાં રાખવા જેવી વાતો</h2>
<ul>
<li>QR ઓછામાં ઓછો 3–4 સેમી પહોળો છાપો જેથી સહેલાઈથી સ્કેન થાય.</li>
<li>જે આઇટમ પૂરી થઈ જાય તેને તે દિવસ માટે “ઉપલબ્ધ નથી” કરી દો.</li>
<li>વડીલ ગ્રાહકો માટે 2–3 છાપેલાં મેનુ કાર્ડ પણ રાખો.</li>
</ul>
<h2>ફક્ત PDF મેનુનો QR જોઈએ છે?</h2>
<p>હાલ ફક્ત તમારા PDF કે ફોટા વાળા મેનુનો QR બનાવવો હોય તો અમારું <a href="{BASE}/free-qr-code-generator">ફ્રી QR કોડ જનરેટર</a> વાપરો.</p>
<p>આખું ડિજિટલ મેનુ અને ઓનલાઇન ઓર્ડર જોઈએ છે? <a href="{BASE}/signup.php">7 દિવસની ફ્રી ટ્રાયલ શરૂ કરો</a>.</p>
HTML],
    ];
}

/** Categories used by the seed posts: slug => [name, description]. */
function blogSeedCategories(): array {
    return [
        'guides'         => ['Guides', 'How-to guides on QR menus, KOT, ordering and restaurant operations.'],
        'business'       => ['Restaurant Business', 'Licences, GST and starting or growing a food business in India.'],
        'hindi-gujarati' => ['हिन्दी / ગુજરાતી', 'Guides in Hindi and Gujarati.'],
    ];
}

/** Insert missing categories + posts. Called by blogSeedSync() only. */
function blogSeedRun(): int {
    $site = (string)getSetting('site_name', 'AK Menu System');
    $base = rtrim(BASE_URL, '/');
    $catIds = [];
    foreach (blogSeedCategories() as $slug => [$name, $desc]) {
        $id = db_val('SELECT id FROM ' . tbl('blog_categories') . ' WHERE slug = :s', [':s' => $slug]);
        if (!$id) { $id = db_insert('blog_categories', ['name' => $name, 'slug' => $slug, 'description' => $desc]); }
        $catIds[$slug] = (int)$id;
    }
    $added = 0; $i = 0;
    foreach (blogSeedPosts() as $p) {
        $i++;
        if (db_val('SELECT id FROM ' . tbl('blog_posts') . ' WHERE slug = :s', [':s' => $p['slug']])) continue;
        $html  = str_replace(['{BASE}', '{SITE}'], [$base, htmlspecialchars($site, ENT_QUOTES, 'UTF-8')], $p['content']);
        $words = count(preg_split('/\s+/u', trim(strip_tags($html))));
        db_insert('blog_posts', [
            'title'            => $p['title'],
            'slug'             => $p['slug'],
            'excerpt'          => $p['excerpt'],
            'content'          => $html,
            'category_id'      => $catIds[$p['cat']] ?? null,
            'tags'             => $p['tags'],
            'meta_description' => $p['excerpt'],
            'author'           => $site,
            'status'           => 'published',
            // Spread the dates so they do not all look published in the same minute.
            'published_at'     => date('Y-m-d H:i:s', strtotime('-' . ($i * 2) . ' days 10:00')),
            'reading_time'     => max(1, (int)ceil($words / 200)),
        ]);
        $added++;
    }
    return $added;
}
