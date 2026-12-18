"""Render the paired Pi Review stage; source and edge traces are in review-pair-view.md."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

SOURCE = 'faa7be82478f365dda9b1ef128058ff13d590a9c'

with Diagram(
    'Pi TASK Review | Existing implementation\n' + SOURCE + '\nDotted arrows: runtime requests and evidence flow',
    filename=str(Path(__file__).with_suffix('')), outformat='png', show=False, direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'fontsize': '16', 'ranksep': '0.65', 'pad': '0.3'},
    node_attr={'fontname': 'DejaVu Sans', 'fontsize': '12', 'shape': 'box', 'style': 'rounded',
               'fixedsize': 'false', 'labelloc': 'c', 'margin': '0.15'},
    edge_attr={'fontname': 'DejaVu Sans', 'fontsize': '11', 'style': 'dotted'},
):
    dispatch = Node('stages.mjs | runStage / runReviewPair\nOwn one TASK lock and one logical Review\nPin exact base, head and working snapshot', nodeid='dispatch')
    with Cluster('Separate fresh SDK sessions, started concurrently'):
        standards = Node('Standards reviewer\nAdopted rules (ST)\nOwn assessment and evidence', nodeid='standards')
        spec = Node('Spec reviewer\nAccepted behavior (SP)\nOwn assessment and evidence', nodeid='spec')
    report = Node('review-pair.mjs | publishReview\nBoth results must apply; neither verdict masks the other\nAtomic canonical report on behalf of designated reviewer', nodeid='report')
    hold = Node('Avoid publishing from an incomplete pair\nKeep prior report and any valid peer result\nRetry the affected pass on the same subject', nodeid='hold')
    intake = Node('repair-owner.mjs | resolveBuild\nSettled standalone Review is retained,\nnot Build or Sync ownership', nodeid='intake')

    dispatch >> Edge(label='1a. Bound Standards request') >> standards
    dispatch >> Edge(label='1b. Bound Spec request') >> spec
    standards >> Edge(label='2a. Settled assessment') >> report
    spec >> Edge(label='2b. Settled assessment') >> report
    dispatch >> Edge(label='Incomplete pair') >> hold
    report >> Edge(label='3. Standalone only: later discovery\nIndirect via sdk-outcome.json, no immediate call') >> intake
