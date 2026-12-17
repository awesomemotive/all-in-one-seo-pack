<template>
	<div class="aioseo-business-info-sidebar">
		<div class="sidebar-row" v-if="locationsList.length && !isLocationPostType()">
			<p class="title">{{ strings.selectLocation }}</p>

			<base-select
				size="medium"
				:options="locationsList"
				:modelValue="getLocationOptions($root.$data.locationId)"
				@update:modelValue="values => $root.$data.locationId = values.value"
				track-by="value"
			/>
		</div>

		<div class="sidebar-row">
			<base-toggle
				v-model="$root.$data.showLabels"
			>
				{{ strings.showLabels }}
			</base-toggle>
		</div>

		<div class="sidebar-row">
			<base-toggle
				v-model="$root.$data.showIcons"
			>
				{{ strings.showIcons }}
			</base-toggle>
		</div>

		<div class="sidebar-row">
			<p class="title">{{strings.businessInfo}}</p>
		</div>

		<div class="sidebar-row">
			<base-toggle
				v-model="$root.$data.showName"
			>
				{{ strings.showName }}
			</base-toggle>
		</div>

		<div class="sidebar-row">
			<base-toggle
				v-model="$root.$data.showAddress"
			>
				{{ strings.address }}
			</base-toggle>
		</div>

		<div class="sidebar-row">
			<base-toggle
				v-model="$root.$data.showPhone"
			>
				{{ strings.phoneNumber }}
			</base-toggle>
		</div>

		<div class="sidebar-row">
			<base-toggle
				v-model="$root.$data.showFax"
			>
				{{ strings.faxNumber }}
			</base-toggle>
		</div>

		<div class="sidebar-row" v-if="$root.$data.showPhone || $root.$data.showFax">
			<base-toggle
				v-model="$root.$data.showCountryCode"
			>
				{{ strings.countryCode }}
			</base-toggle>
		</div>

		<div class="sidebar-row">
			<base-toggle
				v-model="$root.$data.showEmail"
			>
				{{ strings.emailAddress }}
			</base-toggle>
		</div>

		<div class="sidebar-row">
			<base-toggle
				v-model="$root.$data.showVat"
			>
				{{ strings.showVat }}
			</base-toggle>
		</div>

		<div class="sidebar-row">
			<base-toggle
				v-model="$root.$data.showTax"
			>
				{{ strings.showTax }}
			</base-toggle>
		</div>

		<div v-if="$root.$data.showLabels">
			<div class="sidebar-row">
				<p class="title">{{strings.labels}}</p>
			</div>

			<div class="labels">
				<div v-if="$root.$data.showAddress" class="sidebar-row">
					<label>{{ strings.addressLabel }}</label>
					<base-input
						size="small"
						:modelValue="$root.$data.addressLabel"
						@update:modelValue="value => $root.$data.addressLabel = value || undefined"
						:placeholder="defaultLabels.addressLabel"
					/>
				</div>

				<div v-if="$root.$data.showVat" class="sidebar-row">
					<label>{{ strings.vatIdLabel }}</label>
					<base-input
						size="small"
						:modelValue="$root.$data.vatIdLabel"
						@update:modelValue="value => $root.$data.vatIdLabel = value || undefined"
						:placeholder="defaultLabels.vatIdLabel"
					/>
				</div>

				<div v-if="$root.$data.showTax" class="sidebar-row">
					<label>{{ strings.taxIdLabel }}</label>
					<base-input
						size="small"
						:modelValue="$root.$data.taxIdLabel"
						@update:modelValue="value => $root.$data.taxIdLabel = value || undefined"
						:placeholder="defaultLabels.taxIdLabel"
					/>
				</div>

				<div v-if="$root.$data.showPhone" class="sidebar-row">
					<label>{{ strings.phoneLabel }}</label>
					<base-input
						size="small"
						:modelValue="$root.$data.phoneLabel"
						@update:modelValue="value => $root.$data.phoneLabel = value || undefined"
						:placeholder="defaultLabels.phoneLabel"
					/>
				</div>

				<div v-if="$root.$data.showFax" class="sidebar-row">
					<label>{{ strings.faxLabel }}</label>
					<base-input
						size="small"
						:modelValue="$root.$data.faxLabel"
						@update:modelValue="value => $root.$data.faxLabel = value || undefined"
						:placeholder="defaultLabels.faxLabel"
					/>
				</div>

				<div v-if="$root.$data.showEmail" class="sidebar-row">
					<label>{{ strings.emailLabel }}</label>
					<base-input
						size="small"
						:modelValue="$root.$data.emailLabel"
						@update:modelValue="value => $root.$data.emailLabel = value || undefined"
						:placeholder="defaultLabels.emailLabel"
					/>
				</div>
			</div>
		</div>
	</div>
</template>

<script>
import {
	usePostEditorStore,
	useRootStore
} from '@/vue/stores'

import BaseInput from '@/vue/components/common/base/Input'
import BaseSelect from '@/vue/components/common/base/Select'
import BaseToggle from '@/vue/components/common/base/Toggle'

import { __ } from '@/vue/plugins/translations'

import { decode } from 'he'

const td = import.meta.env.VITE_TEXTDOMAIN

export default {
	setup () {
		return {
			postEditorStore : usePostEditorStore(),
			rootStore       : useRootStore()
		}
	},
	components : {
		BaseInput,
		BaseSelect,
		BaseToggle
	},
	data () {
		return {
			locationsList : [],
			// Mirrors the server defaults, which apply while a label is left unset.
			defaultLabels : {
				addressLabel : __('Address:', td),
				vatIdLabel   : __('VAT ID:', td),
				taxIdLabel   : __('Tax ID:', td),
				phoneLabel   : __('Phone:', td),
				faxLabel     : __('Fax:', td),
				emailLabel   : __('Email:', td)
			},
			strings : {
				selectLocation : this.rootStore.aioseo.localBusiness.postTypeSingleLabel,
				showLabels     : __('Show labels', td),
				showIcons      : __('Show icons', td),
				businessInfo   : __('Business Info', td),
				showName       : __('Name', td),
				address        : __('Address', td),
				phoneNumber    : __('Phone Number', td),
				faxNumber      : __('Fax Number', td),
				emailAddress   : __('Email Address', td),
				showVat        : __('Show VAT ID', td),
				showTax        : __('Show Tax ID', td),
				countryCode    : __('Phone/Fax Country Code', td),
				labels         : __('Labels', td),
				addressLabel   : __('Address', td),
				vatIdLabel     : __('Vat ID', td),
				taxIdLabel     : __('Tax ID', td),
				phoneLabel     : __('Phone', td),
				faxLabel       : __('Fax', td),
				emailLabel     : __('Email', td)
			}
		}
	},
	methods : {
		getLocationOptions (option) {
			let selected = this.locationsList.find(u => u.value === option)

			// Default to the first location in the list.
			if (!selected && !this.isLocationPostType() && !this.$root.$data.derivedLocationId) {
				selected = this.locationsList.find(u => !!u)
				if (selected) {
					this.$root.$data.locationId = selected.value
				}
			}

			return selected
		},
		isLocationPostType () {
			return this.postEditorStore.currentPost.postType === this.rootStore.aioseo.localBusiness.postTypeName
		}
	},
	created () {
		if (this.$root.$data.locations) {
			this.$root.$data.locations.forEach(location => {
				this.locationsList.push({
					value : location.id,
					label : decode(location.title.rendered)
				})
			})
		}
	}
}
</script>