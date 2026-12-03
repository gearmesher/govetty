export function normalizePetName(name) {
  return String(name || '')
    .normalize('NFKC')
    .trim()
    .replace(/\s+/g, ' ')
    .toLowerCase();
}

export function isSamePet(existingPet, candidatePet) {
  const existingType = String(existingPet?.type || '').trim().toLowerCase();
  const candidateType = String(candidatePet?.type || '').trim().toLowerCase();
  const candidateName = normalizePetName(candidatePet?.name);

  return (
    candidateName !== '' &&
    existingType !== '' &&
    existingType === candidateType &&
    normalizePetName(existingPet?.name) === candidateName
  );
}
