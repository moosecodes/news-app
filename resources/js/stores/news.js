import { ref } from 'vue'
import { defineStore } from 'pinia'

export const useNewsStore = defineStore('news', () => {
  const searchResults = ref([])
  const trending = ref([])
  const newest = ref([])

  // Ids of articles the signed-in user saved; null until loaded from page props.
  const savedIds = ref(null)

  const initSaved = (ids) => {
    if (savedIds.value === null) savedIds.value = [...(ids ?? [])]
  }
  const isSaved = (id) => (savedIds.value ?? []).includes(id)
  const setSaved = (id, saved) => {
    const ids = (savedIds.value ?? []).filter((x) => x !== id)
    savedIds.value = saved ? [...ids, id] : ids
  }

  return { searchResults, newest, trending, savedIds, initSaved, isSaved, setSaved }
})
