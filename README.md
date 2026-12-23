# Invoice Processor

Reads supplier invoices, matches them against purchase orders and deliveries, and approves the ones with nothing wrong. Everything else goes to a person, with the reasons.

Built with Laravel 13, n8n and the Laravel AI SDK. Harbor Supply Co., its vendors and every invoice here are fictional.

![Invoices that need a decision](docs/invoices.png)
![Reviewing an invoice](docs/review.png)

## How it works

```mermaid
flowchart LR
    form[Upload form<br>n8n] --> api[API]
    web[Dashboard upload] --> api
    api --> same{Same file<br>seen before?}
    same -- yes --> existing[Return the<br>existing invoice]
    same -- no --> read[Read the PDF<br>AI or rules]
    read --> match[Match vendor,<br>order, delivery]
    match --> check{Any issues?}
    check -- no --> approve[Approve]
    check -- yes --> person[Person fixes,<br>accepts or rejects]
    person --> approve
    approve --> bill[Create the bill]
```

Laravel owns the data and every decision. n8n handles the edges: the upload form, the weekday summary email, and reporting workflow failures back to the dashboard.

## What gets held

| Must be fixed first | A person can accept, with a note |
|---|---|
| Unreadable file or missing field | Price above the order |
| Totals that don't add up | More billed than delivered |
| Unknown vendor, or a tax ID we don't know | A line that isn't on the order |
| Bank account differs from the one on file | No matching purchase order |
| Invoice number already used | Same total and similar date as another invoice |
| Someone else's order, wrong currency, bad date | A value we couldn't confirm in the text |
| | Over the automatic approval limit |

## Run it

```bash
cp .env.example .env
docker compose run --rm --no-deps app php artisan key:generate --show   # paste into APP_KEY
docker compose up -d
```

The first start takes about a minute while n8n imports its workflows.

| | |
|---|---|
| Upload form | http://localhost:5678/form/upload-invoice |
| Dashboard | http://localhost:8000 (`clerk@harborsupply.test` or `manager@harborsupply.test`, `password`) |
| Sent email | http://localhost:8025 |

Upload anything from `database/samples`. Start with `01-clean-boxes.pdf`, then `13-new-bank-account.pdf`. The sample invoices are dated December 2026, so the date check will hold them a year later.

Replace the `change-me` values in `.env` before exposing any of this.

### Turn on AI

Without AI, the app reads PDFs that print clear labels such as `Invoice No:`. For other layouts and scans, set `AI_ENABLED=true`, `AI_MODEL` and a key. The defaults point at Gemini's OpenAI-compatible endpoint, which has a free tier. Check its data terms before sending real invoices.

## Design decisions

**The model copies, code calculates.** The model returns amounts as printed text. PHP parses them into integer cents and does all the arithmetic, so a model can't "fix" a total that is wrong.

**Dates are copied too.** `12/04/2026` is April or December depending on the country. Code tries both readings and uses the payment term to choose. If it still can't tell, a person decides. An earlier version let the model convert dates, and one misread month let a duplicate through.

**The document text is the evidence.** Invoice number, order number, tax ID, bank account, dates and total must appear in the PDF's own text. Scans have no text to compare with, so a person always sees them.

**A tax ID beats a name.** If the printed tax ID is unknown, a familiar company name isn't enough to match a vendor. That is how impostor invoices work.

**New bank details take two people.** Whoever confirms the change can't approve the payment.

**Checks run twice.** They run again inside the approval transaction, with the order lines locked. If another invoice used up the same delivery in the meantime, approval stops.

**A server fault isn't a bad invoice.** Damaged PDFs go to a person. A missing tool or a timeout is retried, then shown as a processing failure.

## Results on the sample set

`php artisan invoices:evaluate` runs 28 invoices in three layouts through the whole pipeline: 10 clean and 18 with a planted problem, including two scans and one with hidden instructions for the model.

| | Rules only | Gemini 3.5 Flash-Lite |
|---|---|---|
| Clean invoices approved without a person | 7 of 10 | 10 of 10 |
| Problem invoices held for the right reason | 13 of 18 | 18 of 18 |
| **Problem invoices approved by mistake** | **0** | **0** |

The model column is the same in two consecutive runs, at about 1.2 seconds and 730 tokens per invoice. An earlier run approved one re-issued invoice by mistake after the model misread a date, which led to the date handling described above. The fix was then scored on the same set.

The rules can't read one of the three layouts or the scans. Those are held as unreadable or incomplete, which accounts for all eight misses.

The set is synthetic and small, so it shows the checks work, not how the system would do on your vendors' invoices. Run it with `--driver=ai` to score another model, adding `--delay=5` on a rate-limited plan.

`php artisan samples:build` regenerates the PDFs and their answer key.

## Tests

```bash
composer check   # formatting, static analysis, tests
```

You need `poppler-utils` installed to run them outside Docker.

## Limits

- Bills go to a sandbox. Implement `App\Contracts\AccountingSystem` for QuickBooks, Xero or an ERP.
- Credit notes and tax rules are out of scope.
- The Docker setup uses SQLite and PHP's built-in server, which suit a demo. Use PostgreSQL and a real web server in production.
