import {
  Entity,
  JoinColumn,
  ManyToOne,
  PrimaryColumn,
} from 'typeorm';
import {Client} from "./client";
import {Program} from "./program";

@Entity()
export class ProgramClient {
  @PrimaryColumn()
  programId!: number

  @PrimaryColumn()
  clientId!: number

  @ManyToOne(() => Program, program => program.clients)
  @JoinColumn({ name: 'programId' })
  program!: Program

  @ManyToOne(() => Client, client => client.programs)
  @JoinColumn({ name: 'clientId' })
  client!: Client
}
