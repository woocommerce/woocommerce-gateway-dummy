# WooCommerce Dummy Payments Gateway

A dummy payment gateway for your WooCommerce development needs, with built-in support for subscriptions and the block-based checkout.

### Building instructions

The build generates the translation template, so it needs PHP and [WP-CLI](https://wp-cli.org/) 2.1.0 or newer on your `PATH`.

To build this project, run: 

```
nvm use
npm install
npm run packages-update
npm run build:release
```
