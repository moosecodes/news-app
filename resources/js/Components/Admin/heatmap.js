// Draws heatmap cells onto a canvas: blobs are accumulated as alpha, then the
// alpha is mapped through a one-hue sequential ramp (blue, light -> dark), so
// "more" always reads as darker, never as a rainbow.

const RAMP = ['#cce3fd', '#9dc8f7', '#6aabf1', '#338ced', '#2370cd', '#1757ac', '#0e3d7e']

const hex = (h) => [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16))

let lut = null
const palette = () => {
  if (lut) return lut
  lut = new Uint8ClampedArray(256 * 4)
  const stops = RAMP.map(hex)
  for (let a = 0; a < 256; a++) {
    const t = a / 255
    const pos = t * (stops.length - 1)
    const i = Math.min(stops.length - 2, Math.floor(pos))
    const f = pos - i
    for (let c = 0; c < 3; c++) lut[a * 4 + c] = stops[i][c] + (stops[i + 1][c] - stops[i][c]) * f
    // Faint areas stay see-through so the page under them is readable.
    lut[a * 4 + 3] = a < 3 ? 0 : Math.round(255 * (0.3 + 0.55 * t))
  }
  return lut
}

export const rampCss = `linear-gradient(to right, ${RAMP.join(', ')})`

/** The value that maps to full intensity: the 98th percentile, so one hot cell doesn't wash out the rest. */
export const scaleMax = (cells) => {
  if (!cells.length) return 1
  const sorted = cells.map((c) => c[2]).sort((a, b) => a - b)
  return Math.max(1, sorted[Math.floor(0.98 * (sorted.length - 1))])
}

/**
 * @param canvas  sized to the page (CSS px; drawn at devicePixelRatio)
 * @param cells   [[x 0-99, y row, hits], ...]
 * @param frame   { left, width } of the content column, rowPx, radius
 */
export function drawHeatmap(canvas, cells, { left, width, rowPx, radius, max }) {
  const ratio = window.devicePixelRatio || 1
  const w = canvas.clientWidth
  const h = canvas.clientHeight
  canvas.width = Math.round(w * ratio)
  canvas.height = Math.round(h * ratio)
  const ctx = canvas.getContext('2d', { willReadFrequently: true })
  ctx.setTransform(ratio, 0, 0, ratio, 0, 0)
  ctx.clearRect(0, 0, w, h)
  if (!cells.length) return

  const stamp = document.createElement('canvas')
  const r = radius
  stamp.width = stamp.height = r * 2
  const s = stamp.getContext('2d')
  const g = s.createRadialGradient(r, r, 0, r, r, r)
  g.addColorStop(0, 'rgba(0,0,0,1)')
  g.addColorStop(1, 'rgba(0,0,0,0)')
  s.fillStyle = g
  s.fillRect(0, 0, r * 2, r * 2)

  for (const [x, y, hits] of cells) {
    ctx.globalAlpha = Math.min(1, 0.08 + 0.92 * (hits / max))
    const cx = left + ((x + 0.5) / 100) * width
    const cy = (y + 0.5) * rowPx
    ctx.drawImage(stamp, cx - r, cy - r)
  }
  ctx.globalAlpha = 1

  const image = ctx.getImageData(0, 0, canvas.width, canvas.height)
  const px = image.data
  const colors = palette()
  for (let i = 0; i < px.length; i += 4) {
    const a = px[i + 3]
    px[i] = colors[a * 4]
    px[i + 1] = colors[a * 4 + 1]
    px[i + 2] = colors[a * 4 + 2]
    px[i + 3] = colors[a * 4 + 3]
  }
  ctx.putImageData(image, 0, 0)
}
