( function ( blocks, element, blockEditor, components, i18n ) {
  var el = element.createElement;
  var useBlockProps = blockEditor.useBlockProps;
  var InspectorControls = blockEditor.InspectorControls;
  var PanelBody = components.PanelBody;
  var TextControl = components.TextControl;
  var __ = i18n.__;

  blocks.registerBlockType( 'medianest-upload-manager/file-browser', {
    edit: function ( props ) {
      var attributes = props.attributes;
      var setAttributes = props.setAttributes;
      var blockProps = useBlockProps( { className: 'mediupma-block-editor' } );

      return el(
        'div',
        blockProps,
        el(
          InspectorControls,
          null,
          el(
            PanelBody,
            { title: __( 'Settings', 'medianest-upload-manager' ), initialOpen: true },
            el( TextControl, {
              label: __( 'Folder (optional)', 'medianest-upload-manager' ),
              value: attributes.folder || '',
              onChange: function ( value ) {
                setAttributes( { folder: value } );
              },
            } ),
            el( TextControl, {
              label: __( 'Title', 'medianest-upload-manager' ),
              value: attributes.title || '',
              onChange: function ( value ) {
                setAttributes( { title: value } );
              },
            } )
          )
        ),
        el( 'p', null, __( 'MediaNest File Browser', 'medianest-upload-manager' ) ),
        el(
          'p',
          { className: 'description' },
          attributes.folder
            ? __( 'Folder:', 'medianest-upload-manager' ) + ' ' + attributes.folder
            : __( 'Shows all staging files.', 'medianest-upload-manager' )
        )
      );
    },
    save: function () {
      return null;
    },
  } );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n );
