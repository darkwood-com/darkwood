import {
  Entity,
  JoinColumn,
  ManyToOne,
  PrimaryColumn,
} from 'typeorm';
import {Tag} from "./tag";
import {Program} from "./program";

@Entity()
export class ProgramTag {
  @PrimaryColumn()
  programId!: number

  @PrimaryColumn()
  tagId!: number

  @ManyToOne(() => Program, program => program.tags)
  @JoinColumn({ name: 'programId' })
  program!: Program

  @ManyToOne(() => Tag, tag => tag.programs)
  @JoinColumn({ name: 'tagId' })
  tag!: Tag
}
