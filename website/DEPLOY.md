# hisabkhata.site হোস্ট করার নিয়ম (cPanel)

1. Domain: hisabkhata.site হোস্টিংয়ে যোগ করুন, SSL চালু করুন। PHP 8.1 বা নতুন বেছে নিন।
2. MySQL Databases থেকে একটি ডাটাবেস ও ইউজার বানিয়ে ইউজারকে ALL PRIVILEGES দিন।
3. File Manager-এ সাইটের ফোল্ডারে (সাধারণত public_html) zip আপলোড করে Extract করুন। Settings থেকে "Show Hidden Files" চালু রাখুন।
4. ব্রাউজারে https://hisabkhata.site/install.php খুলে ডাটাবেস ও অ্যাডমিন লগইন দিন। ইনস্টলের পর সাথে সাথে পেজটি বন্ধ হয়ে যায়।
5. https://hisabkhata.site/admin/ এ ঢুকে: অ্যাপ ও কি → অ্যাক্টিভেশন কি, ইমেইল → SMTP ও টেস্ট, পেমেন্ট গেটওয়ে → আগে Sandbox, পরে লাইভ।
6. ছোট অংকে একটি আসল অর্ডার দিয়ে পেমেন্ট, ইমেইল ও ডাউনলোড যাচাই করুন।

আপডেট করার সময় storage ফোল্ডার মুছবেন না। ডাটাবেস ও storage/config.php ব্যাকআপ রাখুন।
