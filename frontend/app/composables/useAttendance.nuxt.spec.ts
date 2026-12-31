import { describe, it, expect, vi, beforeEach } from 'vitest'
import { useAttendance } from './useAttendance'
import type { ApiError, PaginationMeta } from '~/types/api'
import { AttendanceArrival, AttendanceStatus, type AttendanceType } from '~/types/attendance'
import { PlayerStatus, type Player } from '~/types/player'

const MATCH_ID = 7

function makePlayer(id: number, name: string): Player {
  return {
    id,
    name,
    nickname: null,
    rating: 3,
    status: PlayerStatus.Active,
    isGuest: false,
    phone: null,
    positions: [],
    createdAt: '2026-07-01T00:00:00Z',
    updatedAt: '2026-07-01T00:00:00Z',
  }
}

function makeAttendance(id: number, player: Player, status: AttendanceStatus): AttendanceType {
  return {
    id,
    playerId: player.id,
    gameMatchId: MATCH_ID,
    status,
    confirmed: true,
    arrival: AttendanceArrival.OnTime,
    player,
    createdAt: '2026-07-01T00:00:00Z',
    updatedAt: '2026-07-01T00:00:00Z',
  }
}

const ana = makePlayer(1, 'Ana')
const bia = makePlayer(2, 'Bia')
const caio = makePlayer(3, 'Caio')
const meta: PaginationMeta = { current_page: 1, per_page: 15, total: 2, last_page: 1 }

const { construct, list, confirm, updateArrival } = vi.hoisted(() => ({
  construct: vi.fn(),
  list: vi.fn(),
  confirm: vi.fn(),
  updateArrival: vi.fn(),
}))

vi.mock('~/services/AttendanceService', () => ({
  AttendanceService: class {
    constructor(matchId: number) {
      construct(matchId)
    }
    list = list
    confirm = confirm
    updateArrival = updateArrival
  },
}))

/** A promise settled by the test, to observe the state while it is pending. */
function deferred<T>() {
  let resolve!: (value: T) => void
  let reject!: (reason: unknown) => void
  const promise = new Promise<T>((res, rej) => {
    resolve = res
    reject = rej
  })
  return { promise, resolve, reject }
}

/** Load Ana (available) and Caio (injured) into the shared list. */
async function withLoadedList() {
  list.mockResolvedValue({
    data: [
      makeAttendance(10, ana, AttendanceStatus.Available),
      makeAttendance(11, caio, AttendanceStatus.Injured),
    ],
    meta,
  })
  const attendance = useAttendance(MATCH_ID)
  await attendance.fetchList()
  return attendance
}

describe('useAttendance', () => {
  beforeEach(() => {
    vi.resetAllMocks()
    // Reset shared state between tests.
    clearNuxtState()
  })

  it('starts empty, scoped to the given match', () => {
    const { attendances, meta: pageMeta, loading, saving, error } = useAttendance(MATCH_ID)

    expect(construct).toHaveBeenCalledWith(MATCH_ID)
    expect(attendances.value).toEqual([])
    expect(pageMeta.value).toBeNull()
    expect(loading.value).toBe(false)
    expect(saving.value).toBe(false)
    expect(error.value).toBeNull()
  })

  it('loads the list and pagination meta on fetchList', async () => {
    list.mockResolvedValue({ data: [makeAttendance(10, ana, AttendanceStatus.Available)], meta })

    const { attendances, meta: pageMeta, fetchList } = useAttendance(MATCH_ID)
    await fetchList({ per_page: 100 })

    expect(list).toHaveBeenCalledWith({ per_page: 100 })
    expect(attendances.value.map((a) => a.playerId)).toEqual([ana.id])
    expect(pageMeta.value).toEqual(meta)
  })

  it('does not share the list between matches', async () => {
    await withLoadedList()

    expect(useAttendance(MATCH_ID + 1).attendances.value).toEqual([])
  })

  it('captures the error and re-throws when the fetch fails', async () => {
    const failure: ApiError = { message: 'Forbidden' }
    list.mockRejectedValue(failure)

    const { error, loading, fetchList } = useAttendance(MATCH_ID)

    await expect(fetchList()).rejects.toBe(failure)
    expect(error.value).toEqual(failure)
    expect(loading.value).toBe(false)
  })

  it('sends the arrival with the answer and shows both immediately', async () => {
    const { attendances, confirm: doConfirm } = await withLoadedList()
    const request = deferred<{ data: AttendanceType }>()
    confirm.mockReturnValue(request.promise)

    const pending = doConfirm(bia, AttendanceStatus.Available, AttendanceArrival.Late)

    expect(confirm).toHaveBeenCalledWith({
      player_id: bia.id,
      status: AttendanceStatus.Available,
      arrival: AttendanceArrival.Late,
    })
    expect(attendances.value[1]).toMatchObject({
      playerId: bia.id,
      arrival: AttendanceArrival.Late,
    })

    request.resolve({ data: makeAttendance(12, bia, AttendanceStatus.Available) })
    await pending
  })

  it('updates an existing status before the server answers', async () => {
    const { attendances, meta: pageMeta, saving, confirm: doConfirm } = await withLoadedList()
    const request = deferred<{ data: AttendanceType }>()
    confirm.mockReturnValue(request.promise)

    const pending = doConfirm(ana, AttendanceStatus.Missing)

    expect(confirm).toHaveBeenCalledWith({ player_id: ana.id, status: AttendanceStatus.Missing })
    expect(saving.value).toBe(true)
    expect(attendances.value[0]?.status).toBe(AttendanceStatus.Missing)

    const saved = makeAttendance(10, ana, AttendanceStatus.Missing)
    request.resolve({ data: saved })

    expect(await pending).toEqual(saved)
    expect(saving.value).toBe(false)
    expect(attendances.value[0]).toEqual(saved)
    expect(pageMeta.value?.total).toBe(2)
  })

  it('adds a first confirmation in name order, then swaps in the server record', async () => {
    const { attendances, meta: pageMeta, confirm: doConfirm } = await withLoadedList()
    const request = deferred<{ data: AttendanceType }>()
    confirm.mockReturnValue(request.promise)

    const pending = doConfirm(bia, AttendanceStatus.Available)

    expect(attendances.value.map((a) => a.player.name)).toEqual(['Ana', 'Bia', 'Caio'])
    expect(pageMeta.value?.total).toBe(3)

    request.resolve({ data: makeAttendance(12, bia, AttendanceStatus.Available) })
    await pending

    expect(attendances.value.map((a) => a.id)).toEqual([10, 12, 11])
    expect(pageMeta.value?.total).toBe(3)
  })

  it('restores the previous state and re-throws when the confirm fails', async () => {
    const {
      attendances,
      meta: pageMeta,
      saving,
      error,
      confirm: doConfirm,
    } = await withLoadedList()
    const failure: ApiError = { message: 'Only active players can confirm attendance.' }
    confirm.mockRejectedValue(failure)

    await expect(doConfirm(bia, AttendanceStatus.Available)).rejects.toBe(failure)

    expect(attendances.value.map((a) => a.player.name)).toEqual(['Ana', 'Caio'])
    expect(pageMeta.value).toEqual(meta)
    expect(error.value).toEqual(failure)
    expect(saving.value).toBe(false)
  })

  it('replaces the record after marking the arrival', async () => {
    const { attendances, updateArrival: doUpdate } = await withLoadedList()
    const [first] = attendances.value
    const late = { ...first!, arrival: AttendanceArrival.Late }
    updateArrival.mockResolvedValue({ data: late })

    await doUpdate(first!, AttendanceArrival.Late)

    expect(updateArrival).toHaveBeenCalledWith(first!.id, AttendanceArrival.Late)
    expect(attendances.value[0]).toEqual(late)
    expect(attendances.value).toHaveLength(2)
  })

  it('captures and re-throws a failure to mark the arrival', async () => {
    const { attendances, error, updateArrival: doUpdate } = await withLoadedList()
    const failure: ApiError = { message: 'The match is finished.' }
    updateArrival.mockRejectedValue(failure)

    await expect(doUpdate(attendances.value[0]!, AttendanceArrival.Late)).rejects.toBe(failure)

    expect(error.value).toEqual(failure)
    expect(attendances.value[0]!.arrival).toBe(AttendanceArrival.OnTime)
  })
})
