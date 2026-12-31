/**
 * Passes the browser's API calls on to the backend, so any address that opens
 * the page (localhost, the computer's IP, a name) also reaches the API.
 */
export default defineEventHandler((event) => {
  const { apiBaseInternal } = useRuntimeConfig(event)
  const path = event.path.slice('/api/v1'.length)

  return proxyRequest(event, `${apiBaseInternal}${path}`, {
    // proxyRequest drops Accept, and the backend needs it to answer in JSON.
    headers: { accept: getRequestHeader(event, 'accept') ?? 'application/json' },
  })
})
