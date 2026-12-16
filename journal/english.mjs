// Reuse the exact PHP and expected output verified by the field guide.
export function english(key, source, article) {
  const [php, output] = source.match(/```[\s\S]*?```/g)
  if (!php || !output) throw Error('Missing verified sample for ' + key)
  const sample =
    'Follow the [setup guide](../README.md#run-the-guide) and run `php demo/' +
    key +
    '.php` from `field-guide`.\n\n' +
    php +
    '\n\n**Expected output**\n\n' +
    output
  const marker = '<!-- verified-sample -->'
  if (article.split(marker).length !== 2) throw Error('Expected exactly one verified sample for ' + key)
  return article.replace(marker, () => sample)
}
