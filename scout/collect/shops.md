# Shops

Read rules.md first. The studio offers shops a small wholesale range of its own drawings: stickers, prints, sticker sheets, keychains and phone straps; fox, tanuki, shiba, deer, black cats, mushrooms, autumn, cosy tea tables; sage green, cream, soft and kawaii. Shop prices 3 to 12 euros. Original designs only.
Good fit: independent shops that already sell several small illustrators' stationery, stickers, prints, pins or keychains; stationers with a cute or illustrated range; creators' boutiques; kawaii or Japanese-style gift shops with original artists; children's or illustrated-book shops with a gift corner; cat cafés, tea rooms and plant shops with a creators' corner; small nature or museum shops.
Poor fit: chains and franchises, licensed-goods-only shops (figures, official manga goods), luxury design, jewellery or clothes only, souvenir wholesalers, online marketplaces.

1. Check every record of your input file on the shop's own site or page:
   - is it still trading? "open" needs a sign from the last twelve months (opening hours on a living site, a recent post or news); "closed" when a source says it closed; else "unknown".
   - website, public professional contact (address, phone or contact page), Instagram if a page links it.
   - what it sells and its style, in the source's terms; the names of small illustrators or brands it carries, if shown.
   - how it takes creators on: buys (wholesale), takes on deposit, rents a shelf; the exact words in buys_text.
   - fit, 0 to 100, judged on what the pages show: 80 and more, sells the same kind of original illustrated goods in a cute, natural or cosy style; 60 to 79, sells small creators' goods with a compatible style; 40 to 59, possible but thin evidence; under 40, poor. An illustrator's or maker's own list of stockists that names the shop is direct evidence that it sells such goods: 60 or more when that maker's work goes with the studio's style and nothing shows that the shop closed or changed. Judge again from zero; do not keep the old number out of habit. Keep poor ones in the file with their low score.
   - one opening sentence for a first message, about something true and specific to this shop, in the shop's language (field opening_fr, opening_nl, opening_de, opening_en…). No flattery, no claim of having visited.
2. Then add shops of your area that are missing and score 60 or more, the best first. A candidate list may come with your input: names and sites only, most of them do not fit.

One JSON object per line, exactly these fields:
{"name":"","city":"","area":"French département number, or region abroad","country":"FR|BE|CH|LU","kind":"creators_shop|stationer|gift_shop|kawaii_shop|bookshop|cafe_shop|nature_shop|museum_shop|other","website":null,"instagram":null,"contact":null,"sells":"","style":"","buys":"wholesale|deposit|rents_shelf|unknown","buys_text":null,"open_status":"open|closed|unknown","fit":0,"fit_reason":"one plain sentence naming the evidence","pick":["sticker","print","keychain","stickersheet","phonestrap"],"opening_fr":"","sources":["https://…"],"note":"","checked":"today, YYYY-MM-DD"}
"pick": the products that suit this shop, best first. Keep the name and city of a record you check.
Final reply, under 60 words: records checked, added, closed, how many score 60 or more, and what you could not cover. No list.
