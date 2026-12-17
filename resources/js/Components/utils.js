const likeArticle = async ({article_id, source}) => {
  let response = await axios.put('/api/like', { article_id, source })
  return response.data
}

// Saving is per user and needs the session, so it goes through web routes.
const saveArticle = async (articleId, save) => {
  const url = `/articles/${articleId}/save`
  const response = save ? await axios.post(url) : await axios.delete(url)
  return response.data
}

const track = async ({article_id, source}) => {
  let response = await axios.post('/api/viewed', { article_id, source })
  return response.data
}

// Which search result was opened; used to measure search quality.
const logSearchClick = (searchId, articleId, position) =>
  axios.post(`/api/search/${searchId}/click`, { article_id: articleId, position }).catch(() => {})

export { likeArticle, saveArticle, track, logSearchClick }

// Most feeds append " - Source Name" to headlines; the source is shown separately.
const cleanTitle = (title = '') => {
  const i = title.lastIndexOf(' - ')
  return i > 0 && title.length - i <= 45 ? title.slice(0, i) : title
}

// "4h ago" for the last day, otherwise "Dec 15".
const formatDate = (value) => {
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return ''
  const hours = (Date.now() - date.getTime()) / 36e5
  if (hours >= 0 && hours < 1) return 'Just now'
  if (hours >= 0 && hours < 24) return `${Math.floor(hours)}h ago`
  return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' })
}

const plural = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`

export { cleanTitle, formatDate, plural }
