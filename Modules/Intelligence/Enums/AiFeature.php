<?php

declare(strict_types=1);

namespace Modules\Intelligence\Enums;

/**
 * CLA-703: every feature that calls an AI provider. The value is stored in
 * `ai_usage_events.feature`; never rename a value once rows exist.
 */
enum AiFeature: string
{
    case Translation = 'translation';
    case TranslationBatch = 'translation_batch';
    case GalleryMetadata = 'gallery_metadata';
    case ProjectAudit = 'project_audit';
    case ProjectAuditLegacy = 'project_audit_legacy';
    case ProjectStrategy = 'project_strategy';
    case EmployeeAnalysis = 'employee_analysis';
    case CashFlowWatchdog = 'cash_flow_watchdog';
    case TechnicianArchetype = 'technician_archetype';
    case BudgetAssistant = 'budget_assistant';
    case BudgetSimulation = 'budget_simulation';
    case MaterialBrain = 'material_brain';
    case MaintenanceIntake = 'maintenance_intake';
    case LuminaireIdentification = 'luminaire_identification';
    case LuminaireDetection = 'luminaire_detection';
    case FrameTypeIdentification = 'frame_type_identification';
    case FrameTypeImageGeneration = 'frame_type_image_generation';
    case FrameTypeNaming = 'frame_type_naming';
    case LeadSummary = 'lead_summary';
    case ConnectionTest = 'connection_test';
    case DocsEmbedding = 'docs_embedding';
    case OpportunityExtraction = 'opportunity_extraction';
    case ProductPhotoAnalysis = 'product_photo_analysis';
    case Unattributed = 'unattributed';

    /** Module that owns the feature (lowercase module name). */
    public function module(): string
    {
        return match ($this) {
            self::Translation,
            self::TranslationBatch,
            self::ProjectAudit,
            self::BudgetAssistant,
            self::BudgetSimulation,
            self::MaterialBrain,
            self::ConnectionTest,
            self::DocsEmbedding => 'intelligence',
            self::LeadSummary => 'mailing',
            self::GalleryMetadata => 'website',
            self::ProjectAuditLegacy,
            self::ProjectStrategy,
            self::EmployeeAnalysis,
            self::CashFlowWatchdog,
            self::TechnicianArchetype => 'performance',
            self::MaintenanceIntake,
            self::LuminaireIdentification,
            self::LuminaireDetection,
            self::FrameTypeIdentification,
            self::FrameTypeImageGeneration,
            self::FrameTypeNaming => 'fieldops',
            self::OpportunityExtraction => 'opportunities',
            self::ProductPhotoAnalysis => 'magazijn',
            self::Unattributed => 'unknown',
        };
    }

    /**
     * CLA-714: the feature behind a TextGenerationRequest task name (the keys of
     * `intelligence.ai.tasks`, plus the settings screen's "connection_test").
     * An unknown task is Unattributed, never an error.
     */
    public static function fromTask(string $task): self
    {
        return match ($task) {
            'translation' => self::Translation,
            'translation_batch' => self::TranslationBatch,
            'lead_summary' => self::LeadSummary,
            'opportunity_extraction' => self::OpportunityExtraction,
            'product_photo_analysis' => self::ProductPhotoAnalysis,
            'connection_test' => self::ConnectionTest,
            'project_audit' => self::ProjectAudit,
            'project_audit_legacy' => self::ProjectAuditLegacy,
            'project_strategy' => self::ProjectStrategy,
            'employee_analysis' => self::EmployeeAnalysis,
            'cash_flow_watchdog' => self::CashFlowWatchdog,
            'technician_archetype' => self::TechnicianArchetype,
            'budget_assistant' => self::BudgetAssistant,
            'budget_simulation' => self::BudgetSimulation,
            'gallery_metadata' => self::GalleryMetadata,
            'maintenance_intake' => self::MaintenanceIntake,
            'material_brain' => self::MaterialBrain,
            default => self::Unattributed,
        };
    }

    /**
     * CLA-806: the TextGenerationManager task key for this feature, or null
     * when the feature has no configured task (uses module or global settings
     * only). Inverse of fromTask().
     */
    public function task(): ?string
    {
        return match ($this) {
            self::Translation => 'translation',
            self::TranslationBatch => 'translation_batch',
            self::LeadSummary => 'lead_summary',
            self::OpportunityExtraction => 'opportunity_extraction',
            self::ProductPhotoAnalysis => 'product_photo_analysis',
            self::ConnectionTest => 'connection_test',
            self::ProjectAudit => 'project_audit',
            self::ProjectAuditLegacy => 'project_audit_legacy',
            self::ProjectStrategy => 'project_strategy',
            self::EmployeeAnalysis => 'employee_analysis',
            self::CashFlowWatchdog => 'cash_flow_watchdog',
            self::TechnicianArchetype => 'technician_archetype',
            self::BudgetAssistant => 'budget_assistant',
            self::BudgetSimulation => 'budget_simulation',
            self::GalleryMetadata => 'gallery_metadata',
            self::MaintenanceIntake => 'maintenance_intake',
            self::MaterialBrain => 'material_brain',
            default => null,
        };
    }
}
