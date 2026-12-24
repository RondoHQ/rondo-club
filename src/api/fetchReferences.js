// WordPress limits collection requests to 100 posts. Never send an empty include
// list, which WordPress would interpret as a request for the entire collection.
export async function fetchReferences(getCollection, ids, fields = 'id,title', embed) {
  const unique = [...new Set(ids.map(Number).filter(id => Number.isSafeInteger(id) && id > 0))];
  const byId = new Map();
  for (let i = 0; i < unique.length; i += 100) {
    const batch = unique.slice(i, i + 100);
    const { data } = await getCollection({
      include: batch.join(','),
      per_page: batch.length,
      _fields: fields,
      ...(embed && { _embed: embed }),
    });
    for (const post of data) byId.set(Number(post.id), post);
  }
  return unique.map(id => byId.get(id)).filter(Boolean);
}
