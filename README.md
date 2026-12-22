# Skroutz for f-commerce

- Product feed as [Skroutz describes it](https://developer.skroutz.gr/products/xml_feed/): stock, VAT, EAN, brand, color, attributes
- Clothes and shoes with sizes, each with its own stock and price
- Skroutz Analytics, with the payment method
- English and Greek

Needs f-commerce 2.9.0 or newer, and euro.

## Install

In the admin, open **Extensions > Installer > Add from GitHub** and paste `https://github.com/fossasoft/f-commerce-skroutz`. It adds two extensions: the feed in **Extensions > Extensions > Feeds** and Skroutz Analytics in **Analytics**. Press **Install** beside the ones you want and then **Edit**.

Or over SSH, in the shop's folder:

```sh
php fc package github https://github.com/fossasoft/f-commerce-skroutz
php fc extension install feed skroutz
php fc extension install analytics skroutz
```

## The feed

Turn it on, save, and give the address on the settings page to Skroutz. It is an XML file that the shop makes again every 30 minutes, when it is asked for. Use the address of one language only.

| Setting | |
|---|---|
| Product number | The product ID or the model. Do not change it later: Skroutz would see new products. |
| Delivery time, in stock | For products with stock |
| Without stock | For each stock status: leave the products out, or list them with a longer delivery time. Choose a time only when the shop takes orders for them. |
| Options that are sizes | Each size goes with its own stock |
| Attribute that is the color | A product in many colors needs one product for each color |
| Leave out | Products, and categories with everything inside them |

Products without a picture, without a price, or not on sale are always left out. The brand comes from the manufacturer, and the MPN and EAN from the codes of the product; without an MPN the model is sent.

Check the address with the [validator of Skroutz](https://validator.skroutz.gr) before you send it. If a firewall protects the shop, let the addresses of SkroutzBot through: they are on the page above.

## Skroutz Analytics

Write the shop account ID (`SA-…`) that Skroutz gives you. The shop loads the code only after the visitor accepts cookies, and leaves the extra cost of a payment method out of the total.

## Build

`./build.sh` writes `dist/skroutz.fcmod.zip` and its checksum. Raise the version in `package/install.json` for each release.

This extension is made by Fossasoft. Skroutz did not make it and does not support it.
