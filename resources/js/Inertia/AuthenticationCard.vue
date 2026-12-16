<template>
    <div class="flex min-h-screen flex-col items-center bg-zinc-50 px-4 pt-10 sm:justify-center sm:pt-0">
        <div>
            <slot name="logo" />
        </div>

        <div class="mt-8 w-full overflow-hidden rounded-2xl bg-white px-6 py-8 shadow-sm ring-1 ring-zinc-200 sm:max-w-md sm:px-8">
            <slot />
        </div>
    </div>
</template>
