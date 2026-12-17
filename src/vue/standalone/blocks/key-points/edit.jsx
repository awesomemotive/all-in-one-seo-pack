import { getInnerBlocksTemplateProp, useBlockProps } from '../utils'

const { InnerBlocks } = window.wp.blockEditor
const { useEffect } = window.wp.element
const { select, dispatch, subscribe } = window.wp.data

export const template = [ [ 'core/list' ] ]

/**
 * The edit function describes the structure of your block in the context of the
 * editor. This represents what the editor will render when the block is used.
 *
 * @param   {Array}     props The props.
 * @returns {WPElement}       Element to render.
 */
export default function edit (props) {
	const {
		clientId
	} = props
	const blockProps = useBlockProps()

	useEffect(() => {
		const unsubscribe = subscribe(() => {
			const innerBlocks = select('core/block-editor').getBlocks(clientId)
			const listBlock = innerBlocks.find((block) => 'core/list' === block.name)
			if (!listBlock) {
				return
			}

			// Ensure this runs only once.
			unsubscribe()

			// Editors that read the template from the block type settings (WordPress 7.2+, Gutenberg 23.8+)
			// create the list with its first item, so selecting the list would leave the cursor out of the bullet.
			const firstItem = listBlock.innerBlocks?.[0]
			const isNewItem = 'core/list-item' === firstItem?.name && '' === String(firstItem.attributes?.content ?? '')

			dispatch('core/block-editor').selectBlock(isNewItem ? firstItem.clientId : listBlock.clientId)
		})

		// Cleanup subscription when the component is unmounted
		return () => unsubscribe()
	}, [ clientId ])

	return (
		<div {...blockProps}>
			<div id={`aioseo-${clientId}`}>
				<InnerBlocks
					template={getInnerBlocksTemplateProp(template)}
					templateLock="all"
				/>
			</div>
		</div>
	)
}