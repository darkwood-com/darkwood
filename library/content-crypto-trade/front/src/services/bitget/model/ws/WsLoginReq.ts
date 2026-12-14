export class WsLoginReq {
    constructor(
        readonly apiKey: string,
        readonly passphrase: string,
        readonly timestamp: string,
        readonly sign: string,
    ) {}
}
