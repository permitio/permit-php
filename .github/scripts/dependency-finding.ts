export interface DependencyFinding {
  readonly name: string;
  readonly severity: 'critical' | 'high' | 'moderate' | 'low' | 'info' | 'unknown';
  readonly id: string;
}
