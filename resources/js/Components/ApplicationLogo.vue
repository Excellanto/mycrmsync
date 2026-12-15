<template>
	<div v-bind="$attrs" class="flex items-center justify-center">
		<img :src="logo" alt="SalesCaller" class="h-full w-auto object-contain" />
	</div>
</template>
<script setup>
import logo from '../../images/SalesCaller-logo.png';
</script>
