/** Save a file received from the API with the given name. */
export function saveFile(content: Blob, name: string) {
  const url = URL.createObjectURL(content)
  const link = document.createElement('a')
  link.href = url
  link.download = name
  link.click()
  // Phones may still be reading it right after the click.
  setTimeout(() => URL.revokeObjectURL(url), 60_000)
}
