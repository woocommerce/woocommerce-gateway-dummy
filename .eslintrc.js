module.exports = {
	root: true,
	extends: [ 'plugin:@wordpress/eslint-plugin/recommended' ],
	settings: {
		// These packages are webpack externals: WordPress and WooCommerce serve
		// them at run time, so they are not installed in this project.
		'import/core-modules': [
			'@wordpress/data',
			'@wordpress/element',
			'@wordpress/html-entities',
			'@wordpress/i18n',
			'@woocommerce/blocks-registry',
			'@woocommerce/settings',
		],
	},
};
