/**
 * Descarga un PDF de la API (se pide como blob porque la ruta exige el token).
 * Rechaza con el error de axios ya con el mensaje del servidor legible para mensajeError().
 */
export async function descargarPdf (axios, ruta, params, nombre) {
  let res
  try {
    res = await axios.get(ruta, { params, responseType: 'blob' })
  } catch (err) {
    // Con responseType blob el error también llega como blob
    if (err.response?.data instanceof Blob) {
      try { err.response.data = JSON.parse(await err.response.data.text()) } catch { err.response.data = null }
    }
    throw err
  }
  const url = URL.createObjectURL(res.data)
  const a = document.createElement('a')
  a.href = url
  a.download = `${nombre}.pdf`.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9.]+/g, '-')
  a.click()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}
