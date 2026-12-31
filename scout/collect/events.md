# Events

Read rules.md first. The studio sells its own hand-drawn stickers, prints, sticker sheets, keychains and phone straps, 3 to 12 euros each: forest animals, black cats, mushrooms; soft, cosy, kawaii. It looks for stands at conventions and makers' markets.
Wanted: manga, geek, pop-culture, cosplay and fantasy conventions; comics, illustration and small-press fairs; creators' and makers' markets; craft, stationery and creative-hobby fairs; medieval, fantasy and forest fairs with craft stalls; plant or cat fairs with stalls; Christmas markets that take creators.
Not wanted: flea markets, trade-only shows, food-only markets, events that take no outside seller.

1. Check every record of your input file. In this order of value:
   - date of the next edition (after today). Several weekends or a monthly market: the next date, and the rhythm in "note". Only the last edition known: its dates, with date_status "last_edition".
   - attendance: visitors of one whole edition, as a number, with the source's words and the year in attendance_text. Not a social-network count, not the number of exhibitors.
   - the page or form where a small creator applies, and its opening and closing dates.
   - the price a small creator pays for the smallest stand for the whole event. Look in the exhibitor pages and PDFs. Found: price_status "published", the exact offer, size, tax and year in stand_price_text. stand_price includes VAT: when the source gives a price before tax, add the VAT of that country. Free: "free". Looked for and not found: "not_published" and stand_price null.
   - whether outside creators are accepted, the selection rules that matter (original work only, no AI images, professional status, insurance), the organiser's public contact, the website.
   Drop a record that is cancelled, ended for good, outside the wanted list or closed to small creators: keep the line and add "drop":"the reason in a few words, with what shows it".
2. Then add the events of your area that are missing from it, the best attended first. An event counts when a page shows it took place in the last two years or is announced.

Spend your effort on what could earn most: well attended, takes creators, next edition in the coming year. For a small village market, one look is enough.

One JSON object per line, exactly these fields:
{"name":"","kind":"convention|creators_market|craft_fair|illustration_fair|fantasy_fair|christmas_market|other_fair","city":"","area":"French département number, or region abroad","country":"FR|BE|CH|LU|DE|NL|ES|IT|GB","venue":null,"start":"YYYY-MM-DD or null","end":"YYYY-MM-DD or null","date_status":"announced|last_edition|unknown","attendance":null,"attendance_text":null,"stand_price":null,"stand_price_text":null,"price_status":"published|not_published|free","for_creators":"yes|no|unknown","application_url":null,"application_opens":null,"application_closes":null,"application_state":"open|not_open|closed|unknown","contact":null,"website":null,"themes":["manga|geek|fantasy|craft|illustration|nature|cats|christmas|stationery|family"],"rules":null,"sources":["https://…"],"note":"","checked":"today, YYYY-MM-DD"}
stand_price is in euros (convert Swiss francs and pounds at about 1 for 1.07 and 1.15 and keep the original in stand_price_text). Keep the name and city of a record you check. "note" is one or two plain English sentences with what helps decide, nothing about your search.
Final reply, under 60 words: records checked, added, dropped, and what you could not cover. No list.
