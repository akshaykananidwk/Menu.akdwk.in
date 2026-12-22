<?php
/**
 * Hand-written landing-page content (v1.22) so each business-type page and each
 * nearby-city page says something different and useful — not the same template
 * with a name swapped. Used by qr-menu-for.php and digital-menu.php.
 *
 * Only real product features are described. "{SITE}" is replaced with the site name.
 */

/**
 * Business-type pages: /qr-menu-for/{slug}.
 * intro · pains[3] · features[[title, text] x4] · day (how a normal day changes) · faq[[q, a] x2]
 */
function seoTypeContent(): array {
    return [
        'restaurant' => [
            'intro' => 'A family restaurant lives on table turns: guests sit, wait for the card, wait for the captain, wait for the bill. {SITE} removes most of that waiting. Guests scan the QR on the table, see every dish with a photo and price, and the order reaches the kitchen screen the moment they tap “Place order”.',
            'pains' => ['Printed cards get stained and go out of date the day prices change.', 'Captains spend the rush hour walking between tables and the kitchen with slips.', 'At closing, cash, UPI and card totals never quite match the register.'],
            'features' => [['Table QR ordering', 'Each table has its own QR, so the kitchen and the bill always know which table ordered.'], ['Kitchen screen + KOT print', 'Orders appear on the kitchen display and print as KOT; the kitchen can mark items ready.'], ['POS billing with GST', 'Split payments, discounts, service charge and a printed or WhatsApp bill in one tap.'], ['Day close report', 'Cash, UPI and card totals, cancelled items and top dishes for the day — on the owner’s phone.']],
            'day' => 'Lunch rush: guests at six tables order from their phones while the captain handles only the tables that want help. The kitchen sees orders in the sequence they came, and the counter prints each bill already split by table. At night the owner checks the day’s sales and cancelled items from home.',
            'faq' => [['Do my older guests have to use their phones?', 'No. Waiters can still take the order on their own phone with the waiter app, and the POS works at the counter like a normal billing system.'], ['Can I keep my printed menu too?', 'Yes. Many restaurants keep a printed card and add the QR on each table. You can even print a fresh menu card (A4/A5 PDF) from your panel whenever prices change.']],
        ],
        'hotel' => [
            'intro' => 'A hotel serves food in more places than one: the restaurant, the rooms, the lawn and the banquet hall. {SITE} gives each of them its own QR, so a guest in room 204 orders the same way as a guest at table 7, and every order lands on one kitchen screen.',
            'pains' => ['Room-service orders taken by phone get misheard or written on loose paper.', 'Guests ask the reception for the Wi-Fi password again and again.', 'Banquet and party bookings sit in a diary that only one person can read.'],
            'features' => [['Room & table QR codes', 'Print a QR for every room and table; orders show the room or table number.'], ['Wi-Fi and info on the menu', 'Show the Wi-Fi name and password, Instagram and directions right on the digital menu.'], ['Banquet & party bookings', 'Hall calendar with clash check, per-plate packages, advance payments and quotations.'], ['Guest recognition', 'Returning guests are recognised by mobile number with their visits and favourite dishes.']],
            'day' => 'A family checks in at noon, scans the QR on the room’s table tent and orders lunch in Gujarati. The kitchen sees “Room 204”. The same evening the manager books a 120-plate wedding dinner for next month in the banquet calendar and sends the quotation on WhatsApp.',
            'faq' => [['Can room-service orders be added to the room bill?', 'Room orders are saved with the room number. You can bill them at checkout from POS, or settle them one by one — whichever your front office prefers.'], ['Does it work for menus in many languages?', 'Yes. The menu can be shown in up to 10 Indian and foreign languages, and guests pick the language themselves.']],
        ],
        'cafe' => [
            'intro' => 'Cafés sell small tickets in large numbers, often to people who stay for an hour and order twice. {SITE} lets guests re-order from their own seat, shows your shakes and cakes with photos, and keeps happy hours and combos running by themselves.',
            'pains' => ['The counter queue grows every time someone wants “one more cold coffee”.', 'Seasonal specials need a new printed board each time.', 'Regulars get the same treatment as first-time visitors.'],
            'features' => [['Order again from the seat', 'Guests open the same QR menu and add to their running order without standing in line.'], ['Happy hours & combos', 'Time-based discounts and combo meals switch on and off automatically.'], ['Loyalty stamps & coupons', 'Reward the tenth coffee, give birthday coupons and referral offers.'], ['Instagram post maker', 'Turn a dish photo into a ready Instagram post or WhatsApp status from the panel.']],
            'day' => 'At 4 pm the “Coffee Hour 20% off” banner appears on the menu by itself. Students at the corner table order a second round from their phones. In the evening the owner makes an Instagram post for the new hazelnut shake in two minutes.',
            'faq' => [['Can customers pay at the table?', 'Yes, with UPI or online payment if you enable it; or they can pay at the counter as usual.'], ['Will it work with a small counter and one person?', 'Yes. Orders appear on one screen or phone, and you can print KOT and bill from the same device.']],
        ],
        'dhaba' => [
            'intro' => 'Highway dhabas get groups that arrive together, want food fast and leave quickly. {SITE} keeps it simple: a QR on every charpai or table, a menu that loads even on weak signal, and bills that do not stop when the internet does.',
            'pains' => ['Truck drivers and families arrive in waves and everyone wants to order at once.', 'The mobile network on the highway comes and goes.', 'Paper bills make it hard to know the real daily sale.'],
            'features' => [['Light, fast menu', 'The digital menu is a simple web page — no app — and opens quickly on any phone.'], ['Offline billing', 'If the internet drops, POS keeps billing on the device and uploads the bills when the connection returns.'], ['Waiter app', 'Helpers take orders on a basic smartphone; the kitchen sees them instantly.'], ['Daily sales on WhatsApp', 'The owner gets the day’s sales picture on WhatsApp every night.']],
            'day' => 'A bus stops at 9 pm. Two helpers take 14 orders on their phones while some passengers order themselves from the table QR. The network drops for ten minutes; the counter keeps printing bills, and they sync automatically later.',
            'faq' => [['Is the menu in Gujarati and Hindi?', 'Yes — English, Gujarati, Hindi and more. Guests switch the language at the top of the menu.'], ['What if I have no printer?', 'Bills can be sent on WhatsApp, and you can add a thermal printer later.']],
        ],
        'bakery' => [
            'intro' => 'A bakery sells by the piece, by the kilo and by pre-order. {SITE} shows cakes and breads with clear photos and sizes, takes advance orders for birthdays, and tells you what sold out before the shelf is empty.',
            'pains' => ['Customers call to ask “do you have chocolate truffle in 1 kg today?”.', 'Birthday cake orders are written on paper and sometimes missed.', 'Leftover stock at closing is only noticed at closing.'],
            'features' => [['Sizes & weights as variants', 'Show ½ kg, 1 kg, 2 kg with separate prices; add-ons for message and candles.'], ['Scheduled orders', 'Customers pick a date and time for pickup or delivery.'], ['Sold-out switch', 'Mark an item sold out in one tap; the menu updates for everyone.'], ['Stock & recipe cost', 'Track flour, butter and cream; see the cost of each cake from its recipe.']],
            'day' => 'In the morning the owner marks two pastries sold out from the phone. A customer books a 2 kg cake for Saturday 6 pm with “Happy Birthday Riya” as the message. On Friday the order shows up in the kitchen list with the pickup time.',
            'faq' => [['Can I take an advance for cake orders?', 'Yes — online payment if enabled, or record the advance at the counter.'], ['Can I sell eggless and regular versions?', 'Yes, as separate items or as variants, with clear veg / egg markers.']],
        ],
        'sweet-shop' => [
            'intro' => 'A mithai shop is busiest when everyone wants to buy at the same time — Diwali, Raksha Bandhan, weddings. {SITE} shows prices per kilo and per box, takes bulk and gift orders in advance, and lets you bill quickly at the counter.',
            'pains' => ['Festival queues stretch out of the shop.', 'Bulk orders for weddings and offices are tracked on paper.', 'Prices per 250 g, 500 g and 1 kg are hard to show on one board.'],
            'features' => [['Weight-wise prices', 'Show 250 g, 500 g and 1 kg prices for each sweet; gift boxes as separate items.'], ['Company & bulk orders', 'Office Diwali orders on a monthly company bill with GST invoice.'], ['Festival table tents & posters', 'Ready Diwali, Raksha Bandhan and Navratri designs with your QR.'], ['Fast counter POS', 'Search by name, bill in seconds, print or WhatsApp the bill.']],
            'day' => 'Two weeks before Diwali, an office orders 80 kaju katli boxes on its company account. The shop puts a Diwali table tent with the QR at the counter, and customers in the queue choose their boxes on their phones before they reach the counter.',
            'faq' => [['Can I sell by weight?', 'Yes. Add weights as variants with their own price, and change prices any time.'], ['Do you give a GST invoice for company orders?', 'Yes — company orders collect into one monthly bill with GST details that you can print or send.']],
        ],
        'cloud-kitchen' => [
            'intro' => 'A cloud kitchen earns from many brand names cooked in one kitchen. {SITE} gives each brand its own menu link, logo and colour, while all orders arrive on one kitchen screen tagged with the brand.',
            'pains' => ['Aggregator commission eats most of the margin.', 'Two or three brands from one kitchen need separate menus and separate reports.', 'Direct customers have no easy way to reorder.'],
            'features' => [['Brand-wise menus', 'One kitchen, many brands — each with its own name, logo, colour and menu link.'], ['Direct WhatsApp & web orders', 'Customers order directly from your link; no per-order commission from us.'], ['Zomato / Swiggy entry in POS', 'Record aggregator orders in POS so all sales are in one report.'], ['Brand-wise sales report', 'See orders, sales and top dishes per brand.']],
            'day' => 'A customer orders from “Pizza Hub” and another from “Coffee Lab” — both brands of the same kitchen. The kitchen screen shows the brand on each ticket, the rider app takes the deliveries, and the evening report shows which brand earned more.',
            'faq' => [['Can each brand have its own website?', 'Each brand has its own menu link. The restaurant can also have a mini website and its own domain.'], ['Is there a commission on direct orders?', 'No. You pay the yearly plan; direct orders from your menu link carry no per-order commission from us.']],
        ],
        'food-truck' => [
            'intro' => 'A food truck changes location, timing and menu more often than any restaurant. {SITE} keeps one QR that always opens the current menu, so a sticker on the truck works for years.',
            'pains' => ['The menu board does not change as fast as the menu.', 'Customers crowd the window to read prices.', 'There is no record of which spot sold best.'],
            'features' => [['One QR for life', 'Change dishes and prices any time; the same QR shows the latest menu.'], ['Order and wait nearby', 'Customers order from their phone and see a live status until the food is ready.'], ['UPI payments', 'Show your UPI QR on the order screen.'], ['Sales by day and hour', 'See which days and hours sold the most.']],
            'day' => 'The truck parks at a college on weekdays and a beach on Sundays. On Sunday the owner switches on the beach menu items from the phone; customers scan the sticker, order and wait without crowding the window.',
            'faq' => [['Do I need a laptop?', 'No. Everything works on a phone; a small Bluetooth printer is optional.'], ['Can customers see when the food is ready?', 'Yes, the order tracking page updates as you mark the order preparing and ready.']],
        ],
        'fine-dining' => [
            'intro' => 'In fine dining, the menu is part of the experience. {SITE} lets you write proper descriptions, show beautiful photos, pair dishes and keep the service personal, while the floor team still guides the guest.',
            'pains' => ['A tablet menu often feels cheap; a printed one is costly to update.', 'Servers forget a regular’s preferences.', 'Table reservations come from phone, WhatsApp and walk-ins.'],
            'features' => [['Elegant menu templates', 'Choose a premium template, your colours and fonts, with rich dish descriptions.'], ['Guest recognition', 'Visits, favourite dishes, VIP tag and preferences when the guest’s number is entered.'], ['Table reservations', 'Guests book online; the reception sees bookings for the day.'], ['Review replies', 'Draft polite replies to reviews and send thanks to happy guests.']],
            'day' => 'A VIP guest books for 8 pm. When the host types the mobile number at the table, the server sees “VIP · prefers less spicy · last ordered Dal Makhani”. After dinner the guest gets a thank-you message, and the manager replies to their review the next morning.',
            'faq' => [['Can servers still take the order?', 'Yes. Many fine-dining restaurants keep server-led ordering and use the QR menu only for browsing.'], ['Can I hide prices or show them?', 'Prices show by default; you control every item’s description and photo.']],
        ],
        'juice-bar' => [
            'intro' => 'Juice bars sell fast, colourful and seasonal. {SITE} shows every juice and shake with a photo, changes the menu with the season, and keeps the counter queue moving.',
            'pains' => ['Seasonal fruits change the menu every few weeks.', 'Customers ask the same questions about sugar, size and price.', 'Peak hours in summer mean long queues.'],
            'features' => [['Sizes & add-ons', 'Regular / large, with or without sugar, extra dry fruit — all as clear options.'], ['Seasonal items on/off', 'Switch mango items on in April and off in July in one tap.'], ['Counter or kiosk ordering', 'A self-order tablet at the counter lets customers order and pay without waiting.'], ['Combos & happy hours', 'Evening offers that run themselves.']],
            'day' => 'In May the owner switches on six mango items. A tablet kiosk at the counter takes orders while the staff makes juices, and the token number appears for each customer.',
            'faq' => [['Can I show calories or ingredients?', 'Yes, in the dish description.'], ['Do I need a separate kiosk machine?', 'No. Any tablet with a browser works as the self-order kiosk.']],
        ],
        'banquet-hall' => [
            'intro' => 'A banquet hall sells dates, not dishes. {SITE} keeps a clear calendar of every hall and slot, prevents double booking, and turns a family’s enquiry into a quotation, an advance and a kitchen prep sheet.',
            'pains' => ['Two families are told the same date is free.', 'Advances and balance payments are tracked in a notebook.', 'The kitchen gets the final plate count too late.'],
            'features' => [['Hall calendar with clash check', 'Lunch, dinner or full-day slots per hall; a second booking for the same slot is blocked.'], ['Per-plate packages', 'Silver, gold, premium thali packages with minimum guests and GST.'], ['Advance & balance', 'Record every payment; the balance is always calculated.'], ['Quotation & prep sheet', 'Print or WhatsApp the quotation; print a prep sheet for the kitchen.']],
            'day' => 'A family enquires for a 250-guest reception on a Sunday in February. The manager checks the calendar, picks the Gold package, adds decoration as an extra, and sends the quotation on WhatsApp. The ₹50,000 advance is recorded the same day.',
            'faq' => [['Can I manage more than one hall?', 'Yes. Add every hall with its capacity and rent; the calendar shows all of them.'], ['Can the same software run the hall’s restaurant?', 'Yes — menu, orders, billing and the banquet calendar are in one panel.']],
        ],
        'caterer' => [
            'intro' => 'Caterers cook for events and for offices, often both in the same week. {SITE} handles party bookings with per-plate pricing and advances, and offices that eat every day and pay once a month.',
            'pains' => ['Every event needs a quotation, a menu and a plate count.', 'Office tiffin and lunch orders are paid monthly and hard to total.', 'Payments come in parts and are easy to lose track of.'],
            'features' => [['Event bookings', 'Date, venue, guests, per-plate package, extras, advance and balance.'], ['Company monthly bills', 'Offices order on account; one GST bill at month end; mark paid with bank / UPI / cheque.'], ['Credit limit alerts', 'See when a company crosses its credit limit.'], ['Kitchen prep sheet', 'Dish list and quantities for each event.']],
            'day' => 'Monday to Friday, three offices order lunch on their company accounts. On Saturday the caterer serves a 300-plate engagement. On the 1st, the monthly bills for the three offices go out on WhatsApp in one go.',
            'faq' => [['Can each employee’s name be on the company bill?', 'Yes, each order can carry the employee’s name.'], ['Is GST shown on the bills?', 'Yes, with the company GSTIN and the tax breakup.']],
        ],
        'thali-restaurant' => [
            'intro' => 'A thali restaurant serves a fixed spread with unlimited refills — the menu is simple, but the service is constant. {SITE} shows today’s thali items, takes extra sweet or farsan orders from the table, and keeps billing per plate fast.',
            'pains' => ['Guests ask “what is in today’s thali?” at every table.', 'Extra sweets and buttermilk are added at the bill and sometimes missed.', 'Weekend rush means long waiting at the door.'],
            'features' => [['Today’s thali on the menu', 'Update the day’s sabji, dal and sweet each morning in a minute.'], ['Extras from the table', 'Guests add extra sweet, chaas or farsan from the QR; it goes straight to the bill.'], ['Per-plate billing', 'Bill by number of plates with child plates as a variant.'], ['Table waiting list', 'Reception sees reservations and free tables.']],
            'day' => 'At 11 am the manager updates the day’s sabji and sweet. Guests read it on the QR, and the extra gulab jamun they order from the table appears on their bill automatically.',
            'faq' => [['Can I show the menu in Gujarati?', 'Yes. English and Gujarati side by side, and more languages if you need them.'], ['Is there a child plate price?', 'Yes, add it as a variant of the thali.']],
        ],
        'fast-food' => [
            'intro' => 'Fast food is about speed and repeat customers. {SITE} lets customers order at a kiosk or from a QR, shows a token on the kitchen screen, and brings them back with combos and loyalty points.',
            'pains' => ['The counter queue decides how many orders you can take.', 'Combos are confusing on a printed board.', 'Customers come once and are never contacted again.'],
            'features' => [['Self-order kiosk', 'A tablet at the counter takes orders and shows the order number.'], ['Combos & meals', 'Burger + fries + drink combos priced automatically.'], ['Kitchen screen with tokens', 'The kitchen sees orders in sequence and marks them ready.'], ['Loyalty & WhatsApp offers', 'Points on every order and offers sent to regular customers.']],
            'day' => 'At lunch, half of the orders come from the kiosk and the table QR, so the cashier handles only cash customers. Each burger combo prints as one KOT with all items. On Friday regulars get a “weekend combo” offer on WhatsApp.',
            'faq' => [['Do I need special hardware for the kiosk?', 'No — any Android tablet or iPad with a browser.'], ['Can customers pay by UPI at the kiosk?', 'Yes, the kiosk can show your UPI QR after the order.']],
        ],
    ];
}

/** Extra business types (merged into seoCuisineTypes()). [label, plural, emoji, pitch] */
function seoExtraTypes(): array {
    return [
        'restaurant'       => ['Restaurant', 'Restaurants', '🍽️', 'Table QR ordering, kitchen screen, GST billing and daily reports — everything a family restaurant needs in one panel.'],
        'hotel'            => ['Hotel', 'Hotels', '🏨', 'Room and table QR ordering, Wi-Fi on the menu, banquet bookings and one kitchen screen for the whole hotel.'],
        'banquet-hall'     => ['Banquet Hall', 'Banquet Halls', '🎊', 'Hall calendar with clash check, per-plate packages, advances and quotations on WhatsApp.'],
        'caterer'          => ['Caterer', 'Caterers', '🍲', 'Event bookings with per-plate pricing plus monthly company bills for office lunches.'],
        'thali-restaurant' => ['Thali Restaurant', 'Thali Restaurants', '🥘', 'Show today’s thali, take extras from the table and bill per plate in seconds.'],
        'fast-food'        => ['Fast Food Outlet', 'Fast Food Outlets', '🍔', 'Self-order kiosk, combos, token kitchen screen and loyalty points for repeat customers.'],
    ];
}

/**
 * Nearby-city pages (Saurashtra around Dwarka): hand-written local content.
 * intro · who · features[[title, text] x3] · season
 */
function seoCityLocal(): array {
    return [
        'dwarka' => [
            'intro' => 'Dwarka’s restaurants serve pilgrims from every corner of India, many of whom read Hindi, Marathi, Bengali or Tamil better than Gujarati. Most visitors stay a night or two, eat near the temple and leave — so the menu has to be understood at first glance.',
            'who' => 'Bhojanalays and thali houses near Jagat Mandir, hotels and dharamshalas along the main road, tea and nasta counters, and restaurants serving Bet Dwarka and Shivrajpur beach visitors.',
            'features' => [['Menu in the guest’s language', 'Up to 10 languages, chosen by the guest — useful when a bus from Kolkata and one from Pune arrive together.'], ['Hotel room QR', 'Room-service ordering with the room number, plus Wi-Fi details on the menu.'], ['Rush-proof counters', 'Self-order kiosk and offline billing keep the counter running on festival days.']],
            'season' => 'Janmashtami, Holi–Phuldol and the winter holiday season bring the biggest crowds. Festival table tents and happy-hour offers can be switched on for those days only.',
        ],
        'okha' => [
            'intro' => 'Okha is the starting point for the boat to Bet Dwarka, so food here is quick: tea, nasta and simple meals for pilgrims waiting for the ferry, plus local families and port workers.',
            'who' => 'Tea and nasta stalls near the jetty, small lodges, fish and veg restaurants serving port staff, and caterers for local functions.',
            'features' => [['Quick counter ordering', 'Guests scan, order and pick up — handy when everyone is watching the ferry time.'], ['Offline billing', 'If the network drops at a busy moment, bills are saved on the device and synced later.'], ['Simple UPI payments', 'Show your UPI QR with the order.']],
            'season' => 'Pilgrim traffic follows Dwarka’s festival calendar; the same Janmashtami and holiday peaks apply.',
        ],
        'khambhalia' => [
            'intro' => 'Khambhalia is the district headquarters of Devbhumi Dwarka and sits on the busy Jamnagar–Dwarka road. Its restaurants feed government office staff by day, highway travellers on the way to Dwarka, and local families in the evening.',
            'who' => 'Highway hotels and dhabas, Kathiyawadi thali restaurants, sweet and farsan shops known for local ghee preparations, and tiffin services for offices.',
            'features' => [['Company monthly bills', 'Office lunch orders on account, one GST bill at month end.'], ['Highway-ready ordering', 'Travellers order from the table QR while the car is parked; waiter app for groups.'], ['Weight-wise sweet prices', 'Show 250 g / 500 g / 1 kg prices for sweets and farsan.']],
            'season' => 'Travel to Dwarka peaks during Janmashtami and holidays, and wedding season brings bulk sweet orders.',
        ],
        'jamnagar' => [
            'intro' => 'Jamnagar combines an old city of brass workshops and bandhani markets with large refinery townships and defence establishments. That means three different crowds: families in the old city, shift workers and engineers, and visitors on business.',
            'who' => 'Kachori and ghughra shops, family restaurants around Lakhota Lake, cafés for young professionals, caterers supplying company canteens, and hotels hosting business visitors.',
            'features' => [['Corporate accounts', 'Monthly company bills with GST for contractors and offices that order lunch every day.'], ['Multi-outlet control', 'Run two or three outlets in the city from one panel with combined sales.'], ['Evening café crowd', 'Happy hours, combos and Instagram posts for the Lakhota Lake evening crowd.']],
            'season' => 'Navratri garba nights and the Diwali season bring late-night orders; festival offers can run for just those weeks.',
        ],
        'rajkot' => [
            'intro' => 'Rajkot is Saurashtra’s biggest food market, with everything from late-night ganthiya stalls to multi-outlet restaurant brands and busy cloud kitchens. Competition is high, so speed and repeat customers decide who grows.',
            'who' => 'Kathiyawadi dining halls, café chains, pizza and fast-food outlets, cloud kitchens running several brands, sweet shops famous for penda, and large banquet halls for weddings.',
            'features' => [['Cloud-kitchen brands', 'Several brand menus from one kitchen, each with its own link and sales report.'], ['Banquet calendar', 'Clash-free hall booking, packages and advances for the wedding season.'], ['Loyalty & WhatsApp offers', 'Points, coupons and offers that bring regulars back.']],
            'season' => 'The wedding season and Navratri are the busiest times; the Janmashtami fair (Lok Melo) brings visitors from all over Saurashtra.',
        ],
        'porbandar' => [
            'intro' => 'Porbandar welcomes visitors to Kirti Mandir and the Chowpatty sea-front, and is known for its khaja. Restaurants here serve tourists for a few hours, local families on weekends and a fishing-port economy all week.',
            'who' => 'Chowpatty snack stalls, sweet shops selling khaja, family restaurants, hotels for tourists and business visitors, and seafood restaurants near the port.',
            'features' => [['Visitor-friendly menu', 'Photos, prices and languages so first-time visitors order without asking.'], ['Sweet-shop billing', 'Weight-wise prices and gift boxes for khaja and other sweets.'], ['Mini website + Google', 'A website with timings, map and reviews that tourists find on Google.']],
            'season' => 'Gandhi Jayanti (2 October) and the winter months bring the most visitors.',
        ],
        'junagadh' => [
            'intro' => 'Junagadh is the base for Girnar, the Lili Parikrama and trips to Sasan Gir, and it is the home of Kesar mango. Restaurants see huge pilgrim crowds a few days a year and a steady flow of tourists the rest of the time.',
            'who' => 'Thali restaurants and bhojanalays at the foot of Girnar, hotels and resorts towards Sasan Gir, mango and farsan sellers, and caterers for parikrama camps.',
            'features' => [['Resort room ordering', 'QR in every room or cottage, orders tagged with the room.'], ['Self-order kiosk', 'Keeps the counter moving when pilgrim crowds arrive.'], ['Seasonal items', 'Switch Kesar mango specials on in season and off after.']],
            'season' => 'The Lili Parikrama (Kartik), Shivratri fair and the mango season in May–June are the peaks.',
        ],
        'veraval' => [
            'intro' => 'Veraval is a major fishing harbour, and Somnath temple is just next to it. Restaurants serve pilgrims who come for darshan and the evening light-and-sound show, as well as traders and workers from the port.',
            'who' => 'Bhojanalays near Somnath temple, hotels and guest houses, seafood restaurants near the harbour, and tea-nasta counters.',
            'features' => [['Languages for pilgrims', 'Menus in Hindi, Marathi and more for visitors from across India.'], ['Hotel room QR + Wi-Fi', 'Room-service ordering and Wi-Fi details on the menu.'], ['Fast counter billing', 'POS with GST, split payments and WhatsApp bills.']],
            'season' => 'Shravan month, Mahashivratri and the Kartik Purnima fair at Somnath bring the biggest crowds.',
        ],
        'gondal' => [
            'intro' => 'Gondal is a busy trading town between Rajkot and Junagadh with one of Gujarat’s large agricultural market yards. Traders, farmers and highway travellers eat out every day.',
            'who' => 'Kathiyawadi restaurants and dining halls, highway hotels, tea and nasta shops near the market yard, and sweet and farsan shops.',
            'features' => [['Waiter app for groups', 'Large trader groups ordered by one waiter on a phone, straight to the kitchen.'], ['Khata / credit', 'Regular customers can run a credit account and pay later.'], ['Daily WhatsApp summary', 'The day’s sale on the owner’s WhatsApp every night.']],
            'season' => 'Harvest arrivals at the market yard and the wedding season are the busiest periods.',
        ],
        'jetpur' => [
            'intro' => 'Jetpur is known across India for printed sarees and dress material, so restaurants feed factory workers, traders and buyers who come to the town on business.',
            'who' => 'Lunch homes and tiffin services for factories, family restaurants, cafés, and hotels for visiting buyers.',
            'features' => [['Company monthly bills', 'Factory and office lunches on account, billed once a month with GST.'], ['Scheduled orders', 'Offices book lunch for a fixed time each day.'], ['Mini website', 'A simple website with menu, timings and contact for visiting buyers.']],
            'season' => 'Business peaks before Diwali and the wedding season, when buyers visit in large numbers.',
        ],
        'morbi' => [
            'intro' => 'Morbi is India’s ceramic and wall-clock capital. Business visitors, factory owners and their teams eat out daily, and many orders are for offices rather than individuals.',
            'who' => 'Family restaurants, business hotels, cafés, caterers and tiffin services supplying ceramic factories.',
            'features' => [['Corporate accounts', 'Monthly GST bills for factories and offices, with employee names on each order.'], ['Business-hotel ordering', 'Room QR, Wi-Fi on the menu and guest recognition for frequent visitors.'], ['Multi-outlet reports', 'Compare outlets and see combined sales.']],
            'season' => 'Ceramic trade fairs and the Diwali gifting season are the busiest times.',
        ],
        'bhavnagar' => [
            'intro' => 'Bhavnagar is a coastal city with a strong snack culture — ganthiya and fuljar soda are local favourites — and a large student and business population.',
            'who' => 'Ganthiya and farsan shops, cafés near colleges, family restaurants, and caterers for weddings and functions.',
            'features' => [['Café re-ordering', 'Students order again from their seat with the table QR.'], ['Farsan by weight', 'Weight-wise prices and quick counter billing.'], ['Event bookings', 'Per-plate catering packages with advance and balance.']],
            'season' => 'Navratri and the wedding season are the busiest months.',
        ],
    ];
}

/** Extra nearby cities (merged into seoCitySeed()). Same shape as the seed rows. */
function seoExtraCities(): array {
    return [
        ['Khambhalia','ખંભાળિયા','Gujarat','khambhalia',3,22.2026,69.6553,['Kathiyawadi Thali','Ghee Sweets','Ganthiya'],'the district headquarters of Devbhumi Dwarka on the Jamnagar–Dwarka highway'],
        ['Okha','ઓખા','Gujarat','okha',3,22.4677,69.0702,['Tea & Nasta','Fish Curry','Ganthiya'],'the port town where pilgrims board the boat to Bet Dwarka'],
        ['Veraval','વેરાવળ','Gujarat','veraval',3,20.9070,70.3680,['Seafood','Kathiyawadi Thali','Khaman'],'a major fishing harbour right next to Somnath temple'],
        ['Gondal','ગોંડલ','Gujarat','gondal',3,21.9612,70.7939,['Kathiyawadi Thali','Ganthiya','Penda'],'a trading town with one of Saurashtra’s busiest market yards'],
        ['Jetpur','જેતપુર','Gujarat','jetpur',3,21.7547,70.6233,['Kathiyawadi Thali','Farsan','Chai'],'the saree-printing town of Saurashtra'],
    ];
}

/** Short closing section for a local town page (replaces the long generic city text there). */
function cityLocalExtraHtml(array $city, int $liveCount): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $name = $e($city['city_name']);
    $seed = seoCitySeedBySlug($city['slug']);
    $site = $e(getSetting('site_name', 'AK Menu System'));
    $h = '';
    if (!empty($seed['foods'])) {
        $h .= "<h2>On the menu in $name</h2><p>Local favourites like <strong>" . $e(implode(', ', $seed['foods'])) . '</strong> look best with a photo and a clear price. '
            . "Write each dish in English and ગુજરાતી, mark veg / Jain / spicy, and change a price in seconds when the market rate changes.</p>";
    }
    $h .= "<h2>Getting started</h2><p>Create a free account, upload a photo of your current menu and the AI types it in for you. Print the QR standee, put it on the tables and you are live the same day"
        . ($liveCount > 0 ? " — like the $liveCount " . ($liveCount === 1 ? 'restaurant' : 'restaurants') . " in $name already using $site" : '') . '.</p>';
    return $h;
}
