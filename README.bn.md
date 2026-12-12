# bKash Tokenized Checkout PHP — স্বতন্ত্র পেমেন্ট লিংক

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![PHP >= 8.1](https://img.shields.io/badge/PHP-%3E%3D8.1-777BB4.svg)](https://www.php.net/)
[![PHP Lint](https://github.com/shahedulefty/bkash-checkout-page/actions/workflows/lint.yml/badge.svg)](https://github.com/shahedulefty/bkash-checkout-page/actions/workflows/lint.yml)

**কোনো ফ্রেমওয়ার্ক বা Composer ডিপেনডেন্সি ছাড়াই Plain PHP 8.1+ দিয়ে তৈরি হালকা bKash Tokenized Checkout (`v1.2.0-beta`) পেমেন্ট-লিংক পেজ — সাথে SQLite রসিদ এবং বিল্ট-ইন সিকিউরিটি।**

> **সতর্কীকরণ (Disclaimer):** এটি একটি **আনঅফিশিয়াল ও স্বাধীন ওপেন-সোর্স প্রজেক্ট**। এর সাথে **bKash Limited-এর কোনো প্রাতিষ্ঠানিক সম্পর্ক বা অনুমোদন নেই**। bKash হলো bKash Limited-এর ট্রেডমার্ক। বিস্তারিত দেখুন [DISCLAIMER.md](DISCLAIMER.md)।

[Read in English (README.md)](README.md)

---

## bKash payment link

গ্রাহকদের সাথে একটি পেমেন্ট লিংক (`https://pay.example.com/`) অথবা প্রি-ফিল্ড লিংক (`?amount=500&ref=ORDER-1042`) শেয়ার করুন—তারা সরাসরি বিকাশে পেমেন্ট করে তাৎক্ষণিক প্রিন্টযোগ্য রসিদ পাবেন।

### স্ক্রিনশট

<!-- docs/screenshots/ ফোল্ডারে আসল স্ক্রিনশট যোগ করুন -->
| পেমেন্ট ফর্ম | পেমেন্ট রসিদ |
| --- | --- |
| ![Payment Form](docs/screenshots/payment-form.png) | ![Payment Receipt](docs/screenshots/receipt.png) |

## কীভাবে কাজ করে

১. **ফর্ম:** গ্রাহক `index.php` খুলে পরিমাণ ও ঐচ্ছিক রেফারেন্স দিয়ে সাবমিট করেন।
২. **বিকাশ পেজ:** `create.php` SQLite-এ `initiated` রেকর্ড তৈরি করে, বিকাশ `/create` কল করে এবং গ্রাহককে অফিসিয়াল বিকাশ চেকআউট পেজে পাঠায়।
৩. **কলব্যাকে যাচাই:** পেমেন্ট শেষে বিকাশ `callback.php`-তে রিডাইরেক্ট করে, যা `/execute` ও `/payment/status` দিয়ে স্ট্যাটাস, পয়সা অ্যামাউন্ট ও ইনভয়েস যাচাই করে।
৪. **ডাটাবেস থেকে রসিদ:** `receipt.php?t=<receipt_token>` শুধু SQLite ডাটাবেস থেকে রসিদ প্রদর্শন করে।

## কাদের জন্য

- **যাদের জন্য:** যাদের অনুমোদিত **bKash Payment Gateway (PGW) Merchant Account** এবং API ক্রেডেনশিয়াল (`app_key`, `app_secret`, `username`, `password`) রয়েছে।
- **যাদের জন্য নয়:** ব্যক্তিগত (Personal) বিকাশ অ্যাকাউন্ট দিয়ে PGW API ব্যবহার করা যায় না।

## bKash custom amount payment ও মূল ফিচার

- **কাস্টম ও ফিক্সড অ্যামাউন্ট:** গ্রাহক `MIN_AMOUNT`–`MAX_AMOUNT`-এর মধ্যে যেকোনো পরিমাণ লিখতে পারবেন, অথবা `SIGN_SECRET` দিয়ে লক করা লিংকে পেমেন্ট করবেন।
- **bKash tokenized checkout PHP:** কোনো ফ্রেমওয়ার্ক বা Composer ছাড়াই Plain PHP 8.1+।
- **টোকেন ক্যাশিং:** `storage/token.json` (`0600`, `flock`) ফাইলে `id_token` ক্যাশ থাকে এবং মেয়াদ শেষের ~৫ মিনিট আগে `/token/refresh` দিয়ে রিফ্রেশ হয়।
- **রেস-সেফ কলব্যাক ও রিকনসিলিয়েশন:** অ্যাটোমিক `processing` লক, পয়সা (poisha) ভিত্তিক অ্যামাউন্ট যাচাই, অসামঞ্জস্যে `review` স্ট্যাটাস এবং `bin/reconcile.php` ক্রন স্ক্রিপ্ট।
- **ডাটাবেস-ভিত্তিক রসিদ:** `receipt.php?t=<token>` শুধু SQLite থেকে তথ্য দেখায়, URL প্যারামিটার থেকে নয়।
- **সিকিউরিটি:** CSRF টোকেন, IP রেট লিমিটিং, ঐচ্ছিক Cloudflare Turnstile, strict CSP হেডার এবং HTTPS এনফোর্সমেন্ট।

## প্রয়োজনীয়তা

- **PHP 8.1+** এবং এক্সটেনশন: `curl`, `pdo_sqlite`, `mbstring`, `json`
- **HTTPS** (SSL সার্টিফিকেট)
- **ওয়েব সার্ভার** যার Document Root থাকবে `public/` ফোল্ডারে
- **Cron** (`bin/reconcile.php` এবং `bin/backup.php`-এর জন্য)

## ৫ মিনিটে কুইক স্টার্ট

১. কোড নামান (পাবলিক ফোল্ডারের বাইরে রাখুন—শুধু `public/` ওয়েব-অ্যাক্সেসযোগ্য থাকবে):
   - **বিকল্প ১ — Git clone:**
     ```bash
     git clone https://github.com/shahedulefty/bkash-checkout-page.git
     cd bkash-payment-link
     ```
   - **বিকল্প ২ — Releases থেকে ZIP ডাউনলোড:**
     [GitHub Releases](https://github.com/shahedulefty/bkash-checkout-page/releases) থেকে সর্বশেষ ZIP ফাইল ডাউনলোড করে সার্ভারে আনজিপ করুন।
২. `.env.example` থেকে `.env` তৈরি করে বিকাশ ক্রেডেনশিয়াল, `APP_URL`, ও `STORE_NAME` বসান:
   ```bash
   cp .env.example .env
   ```
৩. পারমিশন সেট করুন:
   ```bash
   chmod 750 storage storage/logs
   chmod 640 .env
   ```
৪. ডোমেইনের Document Root সেট করুন `public/` ফোল্ডারে ([cPanel গাইড](docs/install-cpanel.md) | [VPS Nginx গাইড](docs/install-vps-nginx.md))।
৫. এনভায়রনমেন্ট যাচাই করুন:
   ```bash
   php bin/check.php
   ```
৬. ক্রন জব যোগ করুন:
   ```cron
   */5 * * * * php /path/to/bin/reconcile.php
   0 3 * * * php /path/to/bin/backup.php
   ```
   > ব্যাকআপ ফাইলগুলো নিয়মিত সার্ভারের বাইরেও (off-server) কপি করে রাখুন।

## `.env` কনফিগারেশন

| ভ্যারিয়েবল | আবশ্যক | ডিফল্ট | বিবরণ |
| --- | --- | --- | --- |
| `BKASH_ENV` | হ্যাঁ | `sandbox` | টেস্টের জন্য `sandbox`, লাইভের জন্য `production` |
| `BKASH_APP_KEY` | হ্যাঁ | — | bKash PGW App Key |
| `BKASH_APP_SECRET` | হ্যাঁ | — | bKash PGW App Secret |
| `BKASH_USERNAME` | হ্যাঁ | — | bKash PGW API Username |
| `BKASH_PASSWORD` | হ্যাঁ | — | bKash PGW API Password |
| `APP_URL` | হ্যাঁ | `https://pay.example.com` | পাবলিক HTTPS URL (শেষে `/` থাকবে না) |
| `STORE_NAME` | হ্যাঁ | `"My Store"` | ফর্ম ও রসিদে প্রদর্শিত স্টোরের নাম |
| `MIN_AMOUNT` | না | `10` | সর্বনিম্ন পেমেন্ট (BDT) |
| `MAX_AMOUNT` | না | `50000` | সর্বোচ্চ পেমেন্ট (BDT) |
| `SIGN_SECRET` | না | — | ফিক্সড-অ্যামাউন্ট সাইনড লিংকের HMAC-SHA256 সিক্রেট |
| `TRUST_CLOUDFLARE` | না | `false` | Cloudflare প্রক্সির পেছনে থাকলে `true` করুন |
| `TURNSTILE_SITE_KEY` | না | — | Cloudflare Turnstile সাইট কী (খালি রাখলে বন্ধ থাকবে) |
| `TURNSTILE_SECRET_KEY` | না | — | Cloudflare Turnstile সিক্রেট কী |
| `BACKUP_DIR` | না | `storage/backups` | `bin/backup.php`-এর ঐচ্ছিক ব্যাকআপ ফোল্ডার |

## সাইনড লিংক কীভাবে কাজ করে

`.env`-এ `SIGN_SECRET` সেট করলে নিচের মতো HMAC-SHA256 সাইনড লিংক তৈরি করা যায়—এতে `index.php`-তে অ্যামাউন্ট `readonly` থাকে এবং `create.php`-তে সিগনেচার যাচাই হয়।

> **নোট:** সাইনড লিংকগুলো **পুনঃব্যবহারযোগ্য (reusable)** এবং এর কোনো **মেয়াদ শেষ হওয়ার সময় (expiry)** নেই।

```bash
php -r '
$secret = "your_sign_secret";
$amount = number_format(500, 2, ".", "");
$ref = "ORDER-1042";
$sig = hash_hmac("sha256", $amount . "|" . $ref, $secret);
echo "https://pay.example.com/?amount=" . urlencode($amount) . "&ref=" . urlencode($ref) . "&sig=" . $sig . PHP_EOL;
'
```

## সিকিউরিটি মডেল

- **সার্ভার-সাইড যাচাই:** `callback.php` অ্যাটোমিক লক নিয়ে `/execute` ও `/payment/status` যাচাই করে (`statusCode == "0000"`, `statusMessage == "Successful"`, `transactionStatus == "Completed"`, পয়সা অ্যামাউন্ট ও ইনভয়েস ম্যাচ)। অসামঞ্জস্য থাকলে `review` হিসেবে চিহ্নিত হয়।
- **ডাটাবেস-ভিত্তিক রসিদ:** `receipt.php` কেবল SQLite থেকে ৬৪-অক্ষরের `receipt_token` দিয়ে তথ্য পড়ে।
- **বট ও অ্যাবিউজ প্রতিরোধ:** প্রতি IP-তে রেট লিমিট, CSRF টোকেন, strict CSP এবং ঐচ্ছিক Cloudflare Turnstile।

## প্রাইভেসি ও সংরক্ষিত তথ্য

`storage/app.sqlite` ডাটাবেসে প্রতিটি পেমেন্টের সাথে নিচের তথ্য সংরক্ষিত হয়:
- গ্রাহকের **IP অ্যাড্রেস** (রেট লিমিটিং ও অডিটের জন্য)
- ঐচ্ছিক **রেফারেন্স** টেক্সট
- পেমেন্ট সম্পন্ন হওয়ার পর বিকাশ থেকে পাওয়া **পেয়ার নম্বর** (`customer_msisdn`, রসিদে মাস্ক করা থাকে)
- অনুমান-অযোগ্য **`receipt_token`**, `invoice_id`, `payment_id` এবং `trx_id`

মার্চেন্টদের উচিত একটি **ডেটা রিটেনশন পলিসি** নির্ধারণ করা (যেমন নির্দিষ্ট সময় পর পুরনো রেকর্ড ও ব্যাকআপ মুছে ফেলা বা আর্কাইভ করা)।

## টেস্টিং স্ট্যাটাস

বিকাশ প্রোডাকশনে আসল পেমেন্টের মাধ্যমে টেস্ট করা হয়েছে (ডিসেম্বর ২০২৬)। স্যান্ডবক্স ফ্লো টেস্ট করা হয়নি।

## সীমাবদ্ধতা

- শুধু `BDT` কারেন্সি সমর্থিত।
- SQLite ব্যবহার করায় সিঙ্গেল-সার্ভার হোস্টিংয়ের জন্য উপযুক্ত।
- রিফান্ড API বা আলাদা IPN/webhook অন্তর্ভুক্ত নয়।

## ডকুমেন্টেশন ও প্রশ্নোত্তর

- [cPanel ইনস্টল গাইড](docs/install-cpanel.md)
- [VPS Nginx + PHP-FPM গাইড](docs/install-vps-nginx.md)
- [প্রোডাকশনে যাওয়ার চেকলিস্ট](docs/going-live.md)
- [ট্রাবলশুটিং](docs/troubleshooting.md)
- [সাধারণ প্রশ্নোত্তর (FAQ)](docs/faq.md)

## সাপোর্ট

এটি একটি কমিউনিটি ওপেন-সোর্স প্রজেক্ট—কোনো গ্যারান্টিযুক্ত সাপোর্ট বা SLA নেই।
- বাগ রিপোর্টের জন্য **GitHub Issues** ব্যবহার করুন।
- সেটআপ বা ব্যবহারের প্রশ্নের জন্য **GitHub Discussions** ব্যবহার করুন।

## লাইসেন্স

MIT License — দেখুন [LICENSE](LICENSE)।
