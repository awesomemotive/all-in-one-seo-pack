import { __ } from '@/vue/plugins/translations'

const td = import.meta.env.VITE_TEXTDOMAIN

const loadView = view => {
	return () => import(`../views/${view}.vue`)
}

export default [
	{
		path     : '/:pathMatch(.*)*',
		redirect : '/keyword-reports'
	},
	{
		// Same pattern as the REST routes, so a crafted hash can't reach Report.vue.
		path      : '/keyword-reports/:uuid([a-zA-Z0-9-]+)?',
		name      : 'keyword-reports',
		component : loadView('Main'),
		meta      : {
			access         : 'aioseo_ai_insights_settings',
			name           : __('Keyword Reports', td),
			showSaveButton : false,
			label          : 'beta'
		}
	},
	{
		path      : '/brand-tracker',
		name      : 'brand-tracker',
		component : loadView('Main'),
		meta      : {
			access         : 'aioseo_ai_insights_settings',
			name           : __('Brand Tracker', td),
			showSaveButton : false,
			label          : 'coming-soon'
		}
	},
	{
		path      : '/ai-content',
		name      : 'ai-content',
		component : loadView('Main'),
		meta      : {
			access         : 'aioseo_ai_insights_settings',
			name           : __('AI Content', td),
			showSaveButton : true
		}
	},
	{
		path      : '/mcp',
		name      : 'mcp',
		component : loadView('Main'),
		meta      : {
			access         : 'aioseo_ai_insights_settings',
			name           : __('MCP', td),
			showSaveButton : false,
			label          : 'new'
		}
	}
]