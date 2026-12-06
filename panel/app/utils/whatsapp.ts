export interface TextSegment {
  text: string
  bold: boolean
}

/**
 * WhatsApp-style *bold* as segments, rendered with <strong> in the template.
 * No v-html: customer text can never inject markup.
 */
export function whatsappSegments(text: string): TextSegment[] {
  const segments: TextSegment[] = []
  const pattern = /\*([^*\n]+)\*/g
  let last = 0

  for (const match of text.matchAll(pattern)) {
    if (match.index > last) segments.push({ text: text.slice(last, match.index), bold: false })
    segments.push({ text: match[1]!, bold: true })
    last = match.index + match[0].length
  }

  if (last < text.length) segments.push({ text: text.slice(last), bold: false })

  return segments
}

/**
 * Plain text for one-line previews: "*FD-1042*" -> "FD-1042".
 */
export function stripWhatsappFormatting(text: string): string {
  return whatsappSegments(text).map(segment => segment.text).join('')
}
