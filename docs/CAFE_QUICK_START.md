# Cafe quick start — Windows app

Use this temporary setup until hosting is ready. It works without internet for billing, jobs, customers,
expenses, inventory and reports.

## Install and create the administrator

1. Copy `nativephp/electron/dist/Khadavli Digital Hub-1.0.1-setup.exe` to the main cafe PC and run it.
2. The installer is not code-signed yet. If SmartScreen appears, check that the file came from this project,
   then choose **More info → Run anyway**.
3. Open **Khadavli Digital Hub** from the Start menu.
4. On **First-time setup**, enter the owner's name, email and a strong password. This becomes the administrator
   login; the production app has no default password.
5. After login, go to **Configuration → Users** and create a separate operator login for daily counter work.

## Daily access

- Windows app: open **Khadavli Digital Hub** from the Start menu and sign in.
- Current developer site (only while the development server is running): `http://127.0.0.1:8010/login`.
- Future hosted site: use `https://your-domain/login` after hosting and desktop-data migration are complete.

## Data safety

- Use this installation on one main PC only. There is no multi-PC sync or automatic merge.
- Data and private documents live under `%APPDATA%\khadavli-digital-hub`.
- At the end of each day, open **Configuration → Documents & backups → Back up now**.
- Regularly copy the entire `%APPDATA%\khadavli-digital-hub` folder to an external drive.
- Do not uninstall/delete that AppData folder during the temporary local phase.

## Before opening to customers

- Fill **Configuration → Business details** (address, hours and contact information).
- Add actual service prices under **Services & prices**; no prices are preloaded.
- Confirm the receipt width and print one test bill on the cafe printer.
- Record one sample bill/payment and confirm the daily cashbook totals, then remove or reverse the sample cleanly.
- Confirm **Printing & Online Services** and the no-CSC mark appear on login, receipts and the public pages.
