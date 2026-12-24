# ShopStock: testing with the owner (UAT)

Do this with Ama, on **her own phone**, on the live site, before she uses it
for real. About one hour. She does the tapping; you watch and write down
anything that confuses her, even if it "works".

Tick **OK** or write what went wrong. At the end, delete the test sales
(return them) or run the session on a copy of the data.

| # | Task (say it to her in these words) | Expected | OK / notes |
|---|---|---|---|
| 1 | "Open the link and sign in with the password I gave you." | Asked to choose her own password, then Home | |
| 2 | "Put the app on your home screen." | ShopStock bag icon on the home screen; opens full screen | |
| 3 | "Add a new product: deodorant, 10 in a box, GHS 5 a piece, GHS 45 a box, you have 6 boxes." | Product saved; Stock shows 6 boxes (60 pcs) | |
| 4 | "Some goods arrived: 2 boxes of Colgate, one tube broken." | "Add to stock?" pop-up; Colgate goes up by 2 boxes − 1 | |
| 5 | "A customer buys 1 box and 5 pieces of deodorant and one Colgate, paying MoMo." | Total GHS 70 + Colgate price; "Create this sale?" pop-up; receipt | |
| 6 | "Send the receipt on WhatsApp." | WhatsApp opens with the receipt text and the shop name | |
| 7 | "The customer doesn't want the Colgate after all" (before completing a new sale) | Remove takes it off the sale | |
| 8 | "How many deodorants are left, and what is your stock worth?" | Stock: 4 boxes + 5 pcs; total value at the top | |
| 9 | "Download the stock list for Excel." | CSV opens; TOTAL row under every number column | |
| 10 | "Show me this month's sales as a PDF." | Reports → This month → PDF opens / shares | |
| 11 | "A customer brings back 2 pieces of deodorant." | Sales → sale → Return; refund shown; stock +2 | |
| 12 | "One bottle of lotion fell and broke." | Stock adjustment → Damaged → reason; stock −1 | |
| 13 | Turn on **airplane mode**. "Sell one soap." | Offline badge; sale saved on the phone | |
| 14 | Turn airplane mode off. | Sale sent by itself; appears in Sales with a receipt number | |
| 15 | "Try to sell a product that has run out." | It is not in Items | |
| 16 | "Change the shop name on receipts." | More → Settings; new name on the next receipt | |
| 17 | Type a wrong password 5 times (on your phone, not hers) | "Account locked" for 15 minutes; developer can unlock | |
| 18 | Open the site on a laptop | "Open ShopStock on your phone or tablet" page | |
| 19 | (Tablet, if she has one) open the app | Wider layout, 3 product columns, nothing cut off | |
| 20 | Ask: "What would you do if you forgot your password?" | "Call [developer]" | |

## After the session

- [ ] Every row OK, or fixes agreed and dated
- [ ] Ama has the printed training guide (`docs/training/index.html`, print from a browser)
- [ ] Her temporary password is changed; yours too
- [ ] Support screen: backup, activity log and stock checks green the next morning
- [ ] Demo/test sales returned or cleared

Signed off by: ______________________  Date: ____________
